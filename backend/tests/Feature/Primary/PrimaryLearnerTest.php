<?php

declare(strict_types=1);

namespace Tests\Feature\Primary;

use Config\Database;
use Config\Primary;
use Tests\Support\PrimaryTestCase;

/**
 * Child journeys: lessons, server-side marking, idempotent sync and reconciliation across
 * devices, progress states, settings limits, credential separation and the AI-off guarantee.
 *
 * @internal
 */
final class PrimaryLearnerTest extends PrimaryTestCase
{
    private const MATHS = 'en-g3-math-03-add-subtract';

    /** @var array{token: string, id: int, email: string} */
    private array $parent;

    private int $childId;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parent  = $this->adult('parent');
        $this->childId = $this->child($this->parent['token']);
        $this->token   = $this->childToken($this->parent['token'], $this->childId);
    }

    public function testChildSeesOnlyTheirOwnMinimalProfile(): void
    {
        $me = $this->body($this->api('get', 'primary/learner/me', [], $this->token))['learner'];

        $this->assertSame(['id', 'display_name', 'grade', 'avatar', 'language', 'settings'], array_keys($me));
        $this->assertSame('instructions', $me['settings']['read_aloud']);
        $this->assertFalse($me['settings']['decoding_support'], 'decoding targets are not spoken unless an adult chooses');
    }

    public function testChildTokenCannotReachAdultTutorOrAdminRoutes(): void
    {
        foreach ([['get', 'me'], ['post', 'chat/messages'], ['get', 'practice/questions'], ['get', 'primary/guardian/learners'],
            ['get', "primary/guardian/learners/{$this->childId}/export"], ['get', 'primary/teacher/classes'], ['get', 'primary/admin/overview'],
            ['get', 'admin/overview'], ['get', 'primary/content']] as [$method, $path]) {
            $this->api($method, $path, [], $this->token)->assertStatus(401);
        }
    }

    public function testAdultTokensCannotActAsAChild(): void
    {
        foreach ([$this->parent['token'], $this->adult('teacher')['token'], $this->adult('admin')['token'], $this->student()['token'], 'alp_' . str_repeat('0', 64), ''] as $token) {
            $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
            $this->sync($token, [])->assertStatus(401);
        }
    }

    public function testCatalogListsPilotLessonsAndLessonDownloadIsCompleteForOfflineUse(): void
    {
        $catalog = $this->body($this->api('get', 'primary/learner/catalog', [], $this->token));

        $this->assertSame('available', $catalog['content_status']);
        $this->assertCount(8, $catalog['lessons']);
        $this->assertSame(['maths', 'reading'], array_values(array_unique(array_column($catalog['lessons'], 'subject'))));
        $this->assertFalse($catalog['lessons'][0]['reviewed'], 'draft content is labelled as not reviewed');
        $this->assertSame('not_started', $catalog['progress'][0]['status']);

        $lesson = $this->body($this->api('get', 'primary/learner/lessons/' . self::MATHS, [], $this->token));
        $types  = array_column($lesson['steps'], 'type');

        $this->assertContains('teach', $types);
        $this->assertContains('example', $types);
        $this->assertArrayHasKey('hints', $lesson['steps'][2]['item']);
        $this->assertArrayNotHasKey('adult_support', $lesson);

        $this->api('get', 'primary/learner/lessons/nope', [], $this->token)->assertStatus(404);
        $this->api('get', 'primary/learner/lessons/..%2F..%2Fconsent-notice.en', [], $this->token)->assertStatus(404);
    }

    public function testServerMarksAnswersItselfAndIgnoresWhatTheDeviceClaims(): void
    {
        $wrong = $this->answer(self::MATHS, 'p1', '83') + ['correct' => true, 'is_correct' => 1, 'learner_id' => 999, 'skill' => 'x', 'phase' => 'extra'];
        $right = $this->answer(self::MATHS, 'p2', ' 45 ') + ['correct' => false, 'is_correct' => 0];

        $this->assertSame(2, $this->body($this->sync($this->token, [$wrong, $right]))['accepted']);

        $rows = Database::connect()->table('primary_attempts')->where('learner_id', $this->childId)->orderBy('id')->get()->getResultArray();
        $this->assertSame(['0', '1'], array_column($rows, 'is_correct'));
        $this->assertSame([(string) $this->childId, (string) $this->childId], array_column($rows, 'learner_id'));
        $this->assertSame('maths.operations.add_subtract', $rows[0]['skill']);
        $this->assertSame('practice', $rows[0]['phase']);
    }

    public function testResendingTheSameEventsAfterADroppedConnectionStoresThemOnce(): void
    {
        $events = [$this->answer(self::MATHS, 'p1', '84'), $this->answer(self::MATHS, 'p2', '45')];

        $this->assertSame(2, $this->body($this->sync($this->token, $events))['accepted']);
        $again = $this->body($this->sync($this->token, array_merge($events, [$this->answer(self::MATHS, 'p3', '377')])));

        $this->assertSame(1, $again['accepted']);
        $this->assertSame(2, $again['duplicates']);
        $this->assertSame(3, Database::connect()->table('primary_attempts')->where('learner_id', $this->childId)->countAllResults());
    }

    public function testTwoDevicesReconcileToOneHistoryAndTheSecondCanResume(): void
    {
        $tablet = $this->token;
        $phone  = $this->childToken($this->parent['token'], $this->childId);

        // Offline on the tablet: guided items done. Offline on the phone: one overlapping event
        // (same id, e.g. restored from a backup) plus a new one.
        $g1 = $this->answer(self::MATHS, 'g1', '59');
        $g2 = $this->answer(self::MATHS, 'g2', '43');
        $p1 = $this->answer(self::MATHS, 'p1', '84');

        $this->sync($tablet, [$g1, $g2])->assertStatus(200);
        $merged = $this->body($this->sync($phone, [$g2, $p1]));

        $this->assertSame(1, $merged['accepted']);
        $this->assertSame(1, $merged['duplicates']);

        $progress = array_column($merged['progress'], null, 'lesson_id')[self::MATHS];
        $this->assertSame('in_progress', $progress['status']);
        $this->assertEqualsCanonicalizing(['g1', 'g2', 'p1'], $progress['answered_items']);

        // The tablet comes back online and sees the same picture.
        $catalog = $this->body($this->api('get', 'primary/learner/catalog', [], $tablet));
        $this->assertEqualsCanonicalizing(['g1', 'g2', 'p1'], array_column($catalog['progress'], null, 'lesson_id')[self::MATHS]['answered_items']);
    }

    public function testMalformedAndOutOfScopeEventsAreRejectedIndividually(): void
    {
        $good   = $this->answer(self::MATHS, 'p1', '84');
        $result = $this->body($this->sync($this->token, [
            ['id' => 'not-a-uuid'] + $good,
            $this->answer('no-such-lesson', 'p1', '1'),
            $this->answer(self::MATHS, 'zz', '1'),
            ['kind' => 'cheat'] + $this->answer(self::MATHS, 'p1', '1'),
            $this->answer(self::MATHS, 'p1', str_repeat('9', 600)),
            'just a string',
            $good,
        ]));

        $this->assertSame(1, $result['accepted']);
        $this->assertSame(['bad_id', 'unknown_lesson', 'unknown_item', 'bad_kind', 'bad_response', 'bad_id'], array_column($result['rejected'], 'reason'));

        $this->api('post', 'primary/learner/sync', ['events' => 'nope'], $this->token)->assertStatus(422);
        $this->api('post', 'primary/learner/sync', [], $this->token)->assertStatus(422);
        $this->sync($this->token, array_fill(0, config(Primary::class)->maxSyncEvents + 1, $good))->assertStatus(422);
    }

    public function testFutureDeviceClockIsClampedToNow(): void
    {
        $event = ['at' => '2099-01-01T00:00:00Z'] + $this->answer(self::MATHS, 'p1', '84');
        $this->sync($this->token, [$event])->assertStatus(200);

        $this->assertLessThanOrEqual(gmdate('Y-m-d H:i:s'), Database::connect()->table('primary_attempts')->where('learner_id', $this->childId)->get()->getRow('client_at'));
    }

    public function testSyncQuotaIsEnforcedOnTheServer(): void
    {
        config(Primary::class)->syncRequestsPerHour = 2;

        $this->sync($this->token, [])->assertStatus(200);
        $this->sync($this->token, [])->assertStatus(200);
        $this->sync($this->token, [$this->answer(self::MATHS, 'p1', '84')])->assertStatus(429);
        $this->assertSame(0, Database::connect()->table('primary_attempts')->where('learner_id', $this->childId)->countAllResults());
    }

    public function testLessonMovesFromStartedToCompletedAndIsOfferedAgainWhenFirstTriesWereHard(): void
    {
        $status = fn (): string => array_column($this->body($this->api('get', 'primary/learner/catalog', [], $this->token))['progress'], null, 'lesson_id')[self::MATHS]['status'];
        $this->assertSame('not_started', $status());

        // First tries: p1 right, p2/p3/p4 wrong, then each corrected on a retry after a hint.
        $this->sync($this->token, [
            $this->answer(self::MATHS, 'p1', '84'),
            $this->answer(self::MATHS, 'p2', '55'), $this->answer(self::MATHS, 'p2', '45', 2, 1),
            $this->answer(self::MATHS, 'p3', '367'), $this->answer(self::MATHS, 'p3', '377', 2, 1),
            $this->answer(self::MATHS, 'p4', '66'), $this->answer(self::MATHS, 'p4', '54', 2, 2),
        ])->assertStatus(200);
        $this->assertSame('in_progress', $status());

        $this->sync($this->token, [$this->complete(self::MATHS)])->assertStatus(200);
        $this->assertSame('more_practice', $status(), '1 of 4 first tries: the lesson is offered again');

        // The child revisits the skill and does well: the lesson now simply reads as completed.
        $this->sync($this->token, [
            $this->answer(self::MATHS, 'p1', '84'), $this->answer(self::MATHS, 'p2', '45'),
            $this->answer(self::MATHS, 'p3', '377'), $this->answer(self::MATHS, 'p4', '54'),
        ])->assertStatus(200);
        $this->sync($this->token, [$this->complete(self::MATHS)])->assertStatus(200);
        $this->assertSame('completed', $status());

        $adult = array_column($this->body($this->api('get', "primary/guardian/learners/{$this->childId}/activity", [], $this->parent['token']))['lessons'], null, 'lesson_id')[self::MATHS];
        $this->assertSame(2, $adult['times_completed']);
        $this->assertSame(4, $adult['first_try_correct']);
        $this->assertSame(4, $adult['hints_opened']);
        $this->assertNotEmpty($adult['adult_support']);
    }

    public function testProgressNeverContainsRanksScoresOrOtherChildren(): void
    {
        $other = $this->childToken($this->parent['token'], $this->child($this->parent['token'], ['display_name' => 'Sibling']));
        $this->sync($other, [$this->answer(self::MATHS, 'p1', '84'), $this->complete(self::MATHS)])->assertStatus(200);

        $raw = (string) $this->api('get', 'primary/learner/catalog', [], $this->token)->response()->getBody();

        foreach (['Sibling', 'rank', 'score', 'percent', 'leaderboard', 'streak', 'first_try', 'time_spent'] as $absent) {
            $this->assertStringNotContainsString($absent, $raw);
        }

        $this->assertSame('not_started', array_column(json_decode($raw, true)['progress'], null, 'lesson_id')[self::MATHS]['status']);
    }

    public function testChildMayChangeComfortSettingsButNotSupportSettings(): void
    {
        $ok = $this->body($this->api('put', 'primary/learner/settings', ['settings' => ['text_size' => 3, 'contrast' => 'high', 'reduce_motion' => true]], $this->token));
        $this->assertSame(3, $ok['settings']['text_size']);

        $this->api('put', 'primary/learner/settings', ['settings' => ['decoding_support' => true]], $this->token)->assertStatus(403);
        $this->api('put', 'primary/learner/settings', ['settings' => ['read_aloud' => 'off']], $this->token)->assertStatus(403);
        $this->api('put', 'primary/learner/settings', ['settings' => ['text_size' => 99]], $this->token)->assertStatus(422);
        $this->api('put', 'primary/learner/settings', ['settings' => ['role' => 'admin']], $this->token)->assertStatus(422);

        $adult = $this->body($this->api('put', "primary/guardian/learners/{$this->childId}", ['settings' => ['decoding_support' => true]], $this->parent['token']));
        $this->assertTrue($adult['settings']['decoding_support']);
        $this->assertSame(3, $adult['settings']['text_size'], 'the child\'s own choices are kept');
    }

    public function testSignOutEndsOnlyThisDeviceSession(): void
    {
        $other = $this->childToken($this->parent['token'], $this->childId);

        $this->api('post', 'primary/learner/signout', [], $this->token)->assertStatus(200);
        $this->api('get', 'primary/learner/me', [], $this->token)->assertStatus(401);
        $this->api('get', 'primary/learner/me', [], $other)->assertStatus(200);
    }

    public function testNoPrimaryRouteEverCallsAnAiModelEvenIfTheFlagIsSwitchedOn(): void
    {
        config(Primary::class)->aiHelpEnabled = true;

        $this->api('get', 'primary/learner/catalog', [], $this->token)->assertStatus(200);
        $this->api('get', 'primary/learner/lessons/' . self::MATHS, [], $this->token)->assertStatus(200);
        $this->sync($this->token, [$this->answer(self::MATHS, 'p1', '0', 1, 2), $this->complete(self::MATHS)])->assertStatus(200);
        $this->api('get', "primary/guardian/learners/{$this->childId}/activity", [], $this->parent['token'])->assertStatus(200);
        $this->api('get', "primary/guardian/learners/{$this->childId}/export", [], $this->parent['token'])->assertStatus(200);

        $this->assertSame([], $this->claude->calls);
        $this->assertSame('prewritten', (new \App\Libraries\Primary\HelpService())->source());
    }
}
