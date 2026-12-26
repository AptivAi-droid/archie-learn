<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ChatMessageModel;
use App\Models\ChatSessionModel;
use App\Models\ClassEnrollmentModel;
use App\Models\LessonViewModel;
use App\Models\ParentStudentLinkModel;
use App\Models\UserAnswerModel;

/**
 * How a learner's companion ("buddy") grows, worked out on the server from real activity.
 *
 * Nothing here is stored or sent by the browser, so XP, level and stats can't be edited by the
 * client. Daily caps stop a learner farming XP with many tiny actions.
 *
 * XP per day (last 365 days):
 * - 20 for any activity that day (streak day)
 * - 15 per chat session, at most 3 sessions a day
 * - 25 per fully correct practice answer, 10 per partly correct one, at most 10 answers a day
 * - 30 per different lesson topic opened, at most 4 topics a day
 *
 * Level n needs n × 100 XP to reach level n + 1 (same rule the frontend used before).
 * Stages: Hatchling (levels 1–2), Explorer (3–5), Scholar (6–9), Champion (10+).
 */
final class BuddyGrowth
{
    public const XP_ACTIVE_DAY      = 20;
    public const XP_CHAT_SESSION    = 15;
    public const XP_ANSWER_CORRECT  = 25;
    public const XP_ANSWER_PARTIAL  = 10;
    public const XP_LESSON_TOPIC    = 30;
    public const CAP_SESSIONS_DAY   = 3;
    public const CAP_ANSWERS_DAY    = 10;
    public const CAP_LESSONS_DAY    = 4;

    /** Stage name => first level of that stage. */
    public const STAGES = ['Hatchling' => 1, 'Explorer' => 3, 'Scholar' => 6, 'Champion' => 10];

    /**
     * Growth for one learner, from the database.
     *
     * @param int $userId Student
     * @return array{xp_total: int, xp_today: int, level: int, xp_into_level: int, xp_for_next: int, stage: string, stage_index: int, next_stage: ?string, next_stage_level: ?int, stats: array<string, int>}
     */
    public static function forUser(int $userId): array
    {
        $since = Format::now('-365 days');

        $sessions = model(ChatSessionModel::class)->select('id, subject, created_at')
            ->where('user_id', $userId)->where('created_at >=', $since)->findAll();

        $messageCounts = [];
        $recentIds     = array_map(static fn (array $s): int => (int) $s['id'], array_filter(
            $sessions,
            static fn (array $s): bool => (string) $s['created_at'] >= Format::now('-90 days'),
        ));
        if ($recentIds !== []) {
            $rows = model(ChatMessageModel::class)->select('session_id, COUNT(*) AS n')
                ->where('user_id', $userId)->where('role', 'user')->whereIn('session_id', $recentIds)
                ->groupBy('session_id')->findAll();
            foreach ($rows as $r) {
                $messageCounts[(int) $r['session_id']] = (int) $r['n'];
            }
        }

        $answers = model(UserAnswerModel::class)->select('ai_score, max_marks, answered_at')
            ->where('user_id', $userId)->where('answered_at >=', $since)->findAll();

        $views = model(LessonViewModel::class)->select('topic_key, created_at')
            ->where('user_id', $userId)->where('created_at >=', $since)->findAll();

        $classes = model(ClassEnrollmentModel::class)->where('student_id', $userId)->countAllResults();
        $parent  = model(ParentStudentLinkModel::class)->where('student_id', $userId)->countAllResults() > 0;

        return self::compute($sessions, $messageCounts, $answers, $views, $classes, $parent, Format::now());
    }

    /**
     * Pure growth calculation (unit-tested without a database).
     *
     * @param list<array{id?: int|string, subject?: string, created_at: string}>             $sessions      Chat sessions
     * @param array<int, int>                                                               $messageCounts Learner messages per session id (last 90 days)
     * @param list<array{ai_score: int|string|null, max_marks: int|string, answered_at: string}> $answers   Marked answers
     * @param list<array{topic_key: string, created_at: string}>                            $views         Lesson views
     * @param int                                                                           $classes       Classes joined
     * @param bool                                                                          $parentLinked  A parent is linked
     * @param string                                                                        $now           Current DATETIME (Y-m-d H:i:s)
     * @return array{xp_total: int, xp_today: int, level: int, xp_into_level: int, xp_for_next: int, stage: string, stage_index: int, next_stage: ?string, next_stage_level: ?int, stats: array<string, int>}
     */
    public static function compute(array $sessions, array $messageCounts, array $answers, array $views, int $classes, bool $parentLinked, string $now): array
    {
        $days = []; // date => ['sessions' => n, 'correct' => n, 'partial' => n, 'answers' => n, 'topics' => set]

        $day = static function (string $datetime) use (&$days): string {
            $d = substr($datetime, 0, 10);
            $days[$d] ??= ['sessions' => 0, 'correct' => 0, 'partial' => 0, 'answers' => 0, 'topics' => []];

            return $d;
        };

        foreach ($sessions as $s) {
            $days[$day((string) $s['created_at'])]['sessions']++;
        }

        foreach ($answers as $a) {
            $d     = $day((string) $a['answered_at']);
            $max   = max(1, (int) $a['max_marks']);
            $score = (int) ($a['ai_score'] ?? 0);
            $days[$d]['answers']++;
            if ($days[$d]['answers'] <= self::CAP_ANSWERS_DAY) {
                if ($score >= $max) {
                    $days[$d]['correct']++;
                } elseif ($score > 0) {
                    $days[$d]['partial']++;
                }
            }
        }

        foreach ($views as $v) {
            $days[$day((string) $v['created_at'])]['topics'][(string) $v['topic_key']] = true;
        }

        $today   = substr($now, 0, 10);
        $total   = 0;
        $xpToday = 0;

        foreach ($days as $d => $c) {
            $xp = self::XP_ACTIVE_DAY
                + min($c['sessions'], self::CAP_SESSIONS_DAY) * self::XP_CHAT_SESSION
                + $c['correct'] * self::XP_ANSWER_CORRECT
                + $c['partial'] * self::XP_ANSWER_PARTIAL
                + min(count($c['topics']), self::CAP_LESSONS_DAY) * self::XP_LESSON_TOPIC;
            $total += $xp;
            if ($d === $today) {
                $xpToday = $xp;
            }
        }

        [$level, $into] = self::level($total);
        [$stage, $index, $next, $nextLevel] = self::stage($level);

        return [
            'xp_total'         => $total,
            'xp_today'         => $xpToday,
            'level'            => $level,
            'xp_into_level'    => $into,
            'xp_for_next'      => $level * 100,
            'stage'            => $stage,
            'stage_index'      => $index,
            'next_stage'       => $next,
            'next_stage_level' => $nextLevel,
            'stats'            => self::stats($sessions, $messageCounts, $answers, $views, $classes, $parentLinked, $days, $now),
        ];
    }

    /**
     * Level and XP into that level for a total.
     *
     * @return array{0: int, 1: int}
     */
    public static function level(int $total): array
    {
        $level = 1;
        while ($total >= $level * 100) {
            $total -= $level * 100;
            $level++;
        }

        return [$level, $total];
    }

    /**
     * Stage for a level.
     *
     * @return array{0: string, 1: int, 2: ?string, 3: ?int} name, index (0-based), next stage name, its first level
     */
    public static function stage(int $level): array
    {
        $names = array_keys(self::STAGES);
        $index = 0;
        foreach (array_values(self::STAGES) as $i => $from) {
            if ($level >= $from) {
                $index = $i;
            }
        }
        $next = $names[$index + 1] ?? null;

        return [$names[$index], $index, $next, $next === null ? null : self::STAGES[$next]];
    }

    /**
     * The six stats (0–100, starting at 10), earned from activity.
     *
     * @param list<array<string, mixed>>                $sessions      Sessions
     * @param array<int, int>                           $messageCounts Messages per session
     * @param list<array<string, mixed>>                $answers       Answers
     * @param list<array<string, mixed>>                $views         Lesson views
     * @param int                                       $classes       Classes joined
     * @param bool                                      $parentLinked  Parent linked
     * @param array<string, array<string, mixed>>       $days          Activity by date
     * @param string                                    $now           Current DATETIME
     * @return array<string, int>
     */
    private static function stats(array $sessions, array $messageCounts, array $answers, array $views, int $classes, bool $parentLinked, array $days, string $now): array
    {
        $clamp = static fn (float $v): int => (int) max(10, min(100, round($v)));

        // FOCUS: how many messages the learner sticks with per chat session (last 90 days).
        $avgMessages = $messageCounts === [] ? 0.0 : array_sum($messageCounts) / count($messageCounts);

        // CURIOSITY: different lesson topics opened plus different subjects chatted about.
        $topics   = count(array_unique(array_map(static fn (array $v): string => (string) $v['topic_key'], $views)));
        $subjects = count(array_unique(array_map(static fn (array $s): string => (string) ($s['subject'] ?? ''), $sessions)));

        // PERSISTENCE: active days in the last 30.
        $from30 = date('Y-m-d', strtotime($now . ' -29 days'));
        $active = count(array_filter(array_keys($days), static fn (string $d): bool => $d >= $from30));

        // SPEED (practice volume): answers in the last 30 days.
        $recent = array_values(array_filter($answers, static fn (array $a): bool => substr((string) $a['answered_at'], 0, 10) >= $from30));

        // ACCURACY: average percentage on the latest 50 answers.
        usort($answers, static fn (array $a, array $b): int => strcmp((string) $b['answered_at'], (string) $a['answered_at']));
        $latest = array_slice($answers, 0, 50);
        $pct    = $latest === [] ? 0.0 : array_sum(array_map(
            static fn (array $a): float => 100 * min(1, max(0, (int) ($a['ai_score'] ?? 0)) / max(1, (int) $a['max_marks'])),
            $latest,
        )) / count($latest);

        return [
            'FOCUS'         => $clamp(10 + $avgMessages * 12),
            'CURIOSITY'     => $clamp(10 + ($topics + $subjects) * 6),
            'PERSISTENCE'   => $clamp(10 + $active * 3),
            'COLLABORATION' => $clamp(10 + min($classes, 2) * 30 + ($parentLinked ? 30 : 0)),
            'SPEED'         => $clamp(10 + count($recent) * 2),
            'ACCURACY'      => $latest === [] ? 10 : $clamp(10 + $pct * 0.9),
        ];
    }
}
