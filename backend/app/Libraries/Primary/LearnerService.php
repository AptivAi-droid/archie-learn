<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\ApiException;
use App\Models\Primary\PrimaryAttemptModel;
use App\Models\Primary\PrimaryLearnerModel;
use Config\Primary;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * What a signed-in child can do: see their lessons, download a lesson, send practice
 * events and change comfort settings. The child is always the one resolved from the
 * session token; no method accepts a child id from the request.
 */
class LearnerService
{
    /**
     * @param ContentRepository $content  Lesson files
     * @param ProgressService   $progress Summaries
     */
    public function __construct(
        private readonly ContentRepository $content = new ContentRepository(),
        private readonly ProgressService $progress = new ProgressService(),
    ) {
    }

    /**
     * Child-facing view of a profile (nickname, grade, picture, settings - nothing else).
     *
     * @param array<string, mixed> $row primary_learners row
     * @return array<string, mixed>
     */
    public static function presentForChild(array $row): array
    {
        return [
            'id'           => (int) $row['id'],
            'display_name' => $row['display_name'],
            'grade'        => (int) $row['grade'],
            'avatar'       => $row['avatar'],
            'language'     => $row['language'],
            'settings'     => LearnerSettings::decode($row['settings']),
        ];
    }

    /**
     * Lessons available to this child with their progress, plus an honest content status.
     *
     * @param array<string, mixed> $learner Resolved child
     * @return array<string, mixed> { content_status, lessons, progress }
     */
    public function catalog(array $learner): array
    {
        $lessons = $this->lessonsFor($learner);
        $any     = $this->content->forLearner((int) $learner['grade'], (string) $learner['language'], false);

        return [
            // none: nothing written for this grade and language. unreviewed: lessons exist
            // but none has been approved by an educator, so none is shown.
            'content_status' => $lessons !== [] ? 'available' : ($any === [] ? 'none' : 'unreviewed'),
            'lessons'        => array_map(static fn (array $l): array => array_intersect_key(
                ContentRepository::meta($l),
                array_flip(['id', 'version', 'subject', 'order', 'title', 'learner_goal', 'estimated_minutes', 'question_count', 'accessibility']),
            ) + ['reviewed' => $l['review']['status'] === 'approved'], $lessons),
            'progress' => $this->childProgress((int) $learner['id'], $lessons),
        ];
    }

    /**
     * One full lesson for the device to keep for offline practice.
     *
     * It includes the answer key: without it a child with no connection would get no
     * feedback. That is acceptable because this is practice, not assessment, and the server
     * re-marks every answer itself when it syncs.
     *
     * @param array<string, mixed> $learner  Resolved child
     * @param string               $lessonId Lesson id
     * @return array<string, mixed>
     * @throws ApiException 404 when the lesson is not available to this child
     */
    public function lesson(array $learner, string $lessonId): array
    {
        foreach ($this->lessonsFor($learner) as $lesson) {
            if ($lesson['id'] === $lessonId) {
                unset($lesson['adult_support'], $lesson['objective'], $lesson['caps']);

                return $lesson;
            }
        }

        throw new ApiException('That lesson is not available.', 404);
    }

    /**
     * Stores a batch of practice events from a device.
     *
     * Idempotent (a repeated event id is ignored), so a device can safely resend after a
     * dropped connection. Each answer is marked here from the server's own lesson file; a
     * "correct" flag from the device is never read.
     *
     * @param array<string, mixed> $learner Resolved child
     * @param mixed                $events  List of events from the device
     * @return array<string, mixed> { accepted, duplicates, rejected, progress }
     * @throws ApiException 422 malformed batch, 429 over the hourly quota
     */
    public function sync(array $learner, mixed $events): array
    {
        $config    = config(Primary::class);
        $learnerId = (int) $learner['id'];

        if (! is_array($events) || ! array_is_list($events) || count($events) > $config->maxSyncEvents) {
            throw new ApiException('That is too much to save at once.', 422);
        }

        // Server-side quota. If the throttler itself fails the exception propagates: fail closed.
        if (! service('throttler')->check('primary_sync_' . $learnerId, $config->syncRequestsPerHour, HOUR)) {
            throw new ApiException('Saving is paused for a little while. Your work is safe on this device.', 429);
        }

        $model    = model(PrimaryAttemptModel::class);
        $lessons  = array_column($this->lessonsFor($learner), null, 'id');
        $accepted = 0;
        $dupes    = 0;
        $rejected = [];

        foreach ($events as $event) {
            $id = is_array($event) && is_string($event['id'] ?? null) ? strtolower($event['id']) : '';

            try {
                $row = $this->eventRow($learnerId, $id, is_array($event) ? $event : [], $lessons);
            } catch (ApiException $e) {
                $rejected[] = ['id' => $id, 'reason' => $e->getMessage()];

                continue;
            }

            if ($model->where('learner_id', $learnerId)->where('client_event_id', $id)->countAllResults() > 0) {
                $dupes++;

                continue;
            }

            try {
                $ok = $model->insert($row) !== false;
            } catch (Throwable $e) {
                // Two devices raced on the same event id: the unique key kept exactly one copy.
                log_message('info', '[LearnerService::sync] duplicate race: ' . $e->getMessage());
                $dupes++;

                continue;
            }

            if ($ok) {
                $accepted++;
            } else {
                $rejected[] = ['id' => $id, 'reason' => 'invalid'];
            }
        }

        return [
            'accepted'   => $accepted,
            'duplicates' => $dupes,
            'rejected'   => $rejected,
            'progress'   => $this->childProgress($learnerId, array_values($lessons)),
        ];
    }

    /**
     * Changes comfort settings (text size, spacing, contrast, font, motion, calm view).
     *
     * @param array<string, mixed> $learner Resolved child
     * @param mixed                $changes Requested changes
     * @return array<string, mixed> New settings
     * @throws ApiException 403 for adult-only settings, 422 for unknown ones
     */
    public function updateSettings(array $learner, mixed $changes): array
    {
        $settings = LearnerSettings::apply(LearnerSettings::decode($learner['settings']), $changes, false);
        model(PrimaryLearnerModel::class)->update((int) $learner['id'], ['settings' => json_encode($settings)]);

        return $settings;
    }

    /**
     * Progress as the child sees it: per lesson, no scores, no comparison.
     *
     * @param int                        $learnerId Child id
     * @param list<array<string, mixed>> $lessons   Lessons available to the child
     * @return list<array<string, mixed>>
     */
    public function childProgress(int $learnerId, array $lessons): array
    {
        return array_map(static fn (array $l): array => [
            'lesson_id'      => $l['lesson_id'],
            'lesson_version' => $l['lesson_version'],
            'status'         => $l['status'],
            'answered_items' => $l['answered_items'],
        ], $this->progress->summary($learnerId, $lessons)['lessons']);
    }

    /**
     * @param array<string, mixed> $learner Resolved child
     * @return list<array<string, mixed>>
     */
    private function lessonsFor(array $learner): array
    {
        return $this->content->forLearner((int) $learner['grade'], (string) $learner['language'], config(Primary::class)->requireReviewedContent);
    }

    /**
     * Validates one event and builds its row, marking answers on the server.
     *
     * @param int                                 $learnerId Child id
     * @param string                              $id        Client event id
     * @param array<string, mixed>                $event     Raw event
     * @param array<string, array<string, mixed>> $lessons   Lessons available to the child
     * @return array<string, mixed>
     * @throws ApiException With a short machine reason
     */
    private function eventRow(int $learnerId, string $id, array $event, array $lessons): array
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
            throw new ApiException('bad_id');
        }

        $lesson = $lessons[is_string($event['lesson_id'] ?? null) ? $event['lesson_id'] : ''] ?? null;
        $kind   = $event['kind'] ?? null;

        if ($lesson === null) {
            throw new ApiException('unknown_lesson');
        }

        $row = [
            'learner_id'      => $learnerId,
            'client_event_id' => $id,
            'kind'            => $kind,
            'lesson_id'       => $lesson['id'],
            'lesson_version'  => $lesson['version'],
            'skill'           => $lesson['skill'],
            'client_at'       => $this->clientTime($event['at'] ?? null),
        ];

        if ($kind === 'lesson_complete') {
            return $row + ['attempt_no' => 1];
        }

        $step = $kind === 'answer' && is_string($event['item_id'] ?? null) ? ContentRepository::question($lesson, $event['item_id']) : null;

        if ($step === null) {
            throw new ApiException($kind === 'answer' ? 'unknown_item' : 'bad_kind');
        }

        $response = $event['response'] ?? null;
        $encoded  = json_encode($response, JSON_UNESCAPED_UNICODE);

        if ($encoded === false || strlen($encoded) > 500) {
            throw new ApiException('bad_response');
        }

        return $row + [
            'item_id'    => $step['id'],
            'phase'      => $step['phase'],
            'attempt_no' => max(1, min(20, (int) ($event['attempt_no'] ?? 1))),
            'response'   => $encoded,
            'is_correct' => Marker::mark($step['item'], $response) ? 1 : 0,
            'hints_used' => max(0, min(5, (int) ($event['hints_used'] ?? 0))),
        ];
    }

    /**
     * Device time of the event, never later than now (a wrong device clock cannot post-date work).
     *
     * @param mixed $at ISO-8601 string from the device
     */
    private function clientTime(mixed $at): string
    {
        $utc = new DateTimeZone('UTC');
        $now = new DateTimeImmutable('now', $utc);

        try {
            $time = is_string($at) && strlen($at) <= 40 ? (new DateTimeImmutable($at))->setTimezone($utc) : $now;
        } catch (Throwable) {
            $time = $now;
        }

        return ($time > $now ? $now : $time)->format('Y-m-d H:i:s');
    }
}
