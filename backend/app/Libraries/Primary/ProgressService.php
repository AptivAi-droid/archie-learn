<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\Format;
use App\Models\Primary\PrimaryAttemptModel;
use Config\Primary;

/**
 * Turns a child's practice events into a plain summary per lesson.
 *
 * What this deliberately does not do: measure time in the app, rank or compare children,
 * give a score out of 100, or label a child. "more_practice" describes a lesson, not a
 * child, and the threshold is an untested design HYPOTHESIS (Config\Primary).
 */
class ProgressService
{
    /**
     * @param ContentRepository $content Lesson files
     */
    public function __construct(private readonly ContentRepository $content = new ContentRepository())
    {
    }

    /**
     * Summary for one child across the lessons available to them.
     *
     * @param int                        $learnerId Child id
     * @param list<array<string, mixed>> $lessons   Lessons to report on
     * @return array{lessons: list<array<string, mixed>>, last_practised_at: ?string}
     */
    public function summary(int $learnerId, array $lessons): array
    {
        $rows = model(PrimaryAttemptModel::class)
            ->where('learner_id', $learnerId)
            ->orderBy('client_at', 'ASC')->orderBy('id', 'ASC')
            ->findAll();

        $byLesson = [];
        $last     = null;

        foreach ($rows as $row) {
            $byLesson[$row['lesson_id']][] = $row;
            $last = max($last ?? '', (string) $row['client_at']);
        }

        return [
            'lessons'           => array_map(fn (array $l): array => $this->lessonSummary($l, $byLesson[$l['id']] ?? []), $lessons),
            'last_practised_at' => Format::iso($last),
        ];
    }

    /**
     * @param array<string, mixed>       $lesson Lesson file
     * @param list<array<string, mixed>> $rows   This child's events for the lesson, oldest first
     * @return array<string, mixed>
     */
    private function lessonSummary(array $lesson, array $rows): array
    {
        $config      = config(Primary::class);
        $completedAt = null;
        $completions = 0;
        $firstTry    = [];
        $sinceDone   = [];
        $hints       = 0;

        foreach ($rows as $row) {
            if ($row['kind'] === 'lesson_complete') {
                $completedAt = (string) $row['client_at'];
                $completions++;
                $sinceDone = [];

                continue;
            }

            $sinceDone[$row['item_id']] = true;
            $hints += (int) $row['hints_used'];

            // Latest first try per independent-practice item; guided items are taught, not counted.
            if ((int) $row['attempt_no'] === 1 && in_array($row['phase'], ['practice', 'extra'], true) && $row['is_correct'] !== null) {
                $firstTry[$row['item_id']] = (int) $row['is_correct'] === 1;
            }
        }

        $total   = count($firstTry);
        $correct = count(array_filter($firstTry));
        $status  = $rows === [] ? 'not_started' : ($completions === 0 ? 'in_progress' : 'completed');

        if ($status === 'completed' && $total >= $config->morePracticeMinAnswers && $correct / $total < $config->morePracticeBelow) {
            $status = 'more_practice';
        }

        return [
            'lesson_id'         => $lesson['id'],
            'lesson_version'    => $lesson['version'],
            'subject'           => $lesson['subject'],
            'title'             => $lesson['title'],
            'learner_goal'      => $lesson['learner_goal'],
            'objective'         => $lesson['objective'],
            'skill'             => $lesson['skill'],
            'status'            => $status,
            'times_completed'   => $completions,
            'completed_at'      => Format::iso($completedAt),
            'first_try_correct' => $correct,
            'first_try_total'   => $total,
            'hints_opened'      => $hints,
            // Items answered since the last completion: lets another device resume the lesson.
            'answered_items'    => $completions > 0 && $sinceDone === [] ? [] : array_keys($sinceDone),
            'adult_support'     => $lesson['adult_support'],
            'review_status'     => $lesson['review']['status'],
        ];
    }
}
