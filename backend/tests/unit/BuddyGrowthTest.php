<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\BuddyGrowth;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Companion growth worked out on the server.
 *
 * @internal
 */
final class BuddyGrowthTest extends CIUnitTestCase
{
    private const NOW = '2026-12-26 12:00:00';

    public function testLevelsAndStages(): void
    {
        $this->assertSame([1, 0], BuddyGrowth::level(0));
        $this->assertSame([1, 99], BuddyGrowth::level(99));
        $this->assertSame([2, 0], BuddyGrowth::level(100));
        $this->assertSame([3, 50], BuddyGrowth::level(350));
        $this->assertSame(['Hatchling', 0, 'Explorer', 3], BuddyGrowth::stage(2));
        $this->assertSame(['Explorer', 1, 'Scholar', 6], BuddyGrowth::stage(3));
        $this->assertSame(['Champion', 3, null, null], BuddyGrowth::stage(12));
    }

    public function testDailyCapsStopFarming(): void
    {
        $sessions = array_fill(0, 10, ['subject' => 'Mathematics', 'created_at' => '2026-12-26 08:00:00']);
        $answers  = array_fill(0, 30, ['ai_score' => 4, 'max_marks' => 4, 'answered_at' => '2026-12-26 09:00:00']);
        $views    = [];
        foreach (range(1, 10) as $i) {
            $views[] = ['topic_key' => "Mathematics::10::Topic {$i}", 'created_at' => '2026-12-26 10:00:00'];
        }

        $g = BuddyGrowth::compute($sessions, [], $answers, $views, 0, false, self::NOW);

        // 20 + 3×15 + 10×25 + 4×30
        $this->assertSame(435, $g['xp_total']);
        $this->assertSame(435, $g['xp_today']);
    }

    public function testPartialAndWrongAnswersAndSeparateDays(): void
    {
        $answers = [
            ['ai_score' => 2, 'max_marks' => 4, 'answered_at' => '2026-12-25 09:00:00'],
            ['ai_score' => 0, 'max_marks' => 4, 'answered_at' => '2026-12-25 09:05:00'],
            ['ai_score' => 3, 'max_marks' => 3, 'answered_at' => '2026-12-26 09:00:00'],
        ];

        $g = BuddyGrowth::compute([], [], $answers, [], 0, false, self::NOW);

        // Day 1: 20 + 10. Day 2: 20 + 25.
        $this->assertSame(75, $g['xp_total']);
        $this->assertSame(45, $g['xp_today']);
        $this->assertSame(55, $g['stats']['ACCURACY']); // 10 + 0.9 × ((50 + 0 + 100) / 3)
    }

    public function testStatsAreEarnedNotRandom(): void
    {
        $empty = BuddyGrowth::compute([], [], [], [], 0, false, self::NOW)['stats'];
        $this->assertSame(['FOCUS' => 10, 'CURIOSITY' => 10, 'PERSISTENCE' => 10, 'COLLABORATION' => 10, 'SPEED' => 10, 'ACCURACY' => 10], $empty);

        $sessions = [['id' => 1, 'subject' => 'Mathematics', 'created_at' => '2026-12-20 08:00:00'], ['id' => 2, 'subject' => 'History', 'created_at' => '2026-12-26 08:00:00']];
        $stats    = BuddyGrowth::compute($sessions, [1 => 6, 2 => 4], [], [], 1, true, self::NOW)['stats'];

        $this->assertSame(70, $stats['FOCUS']);         // 10 + 5 × 12
        $this->assertSame(22, $stats['CURIOSITY']);     // 10 + 2 subjects × 6
        $this->assertSame(16, $stats['PERSISTENCE']);   // 10 + 2 days × 3
        $this->assertSame(70, $stats['COLLABORATION']); // 10 + 30 class + 30 parent
    }
}
