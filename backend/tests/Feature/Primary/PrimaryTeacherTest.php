<?php

declare(strict_types=1);

namespace Tests\Feature\Primary;

use Tests\Support\PrimaryTestCase;

/**
 * Teacher and admin access: only authorised children, revoked access, role boundaries.
 *
 * @internal
 */
final class PrimaryTeacherTest extends PrimaryTestCase
{
    private const LESSON = 'en-g3-read-01-digraphs';

    /**
     * @return array{teacher: array<string, mixed>, parent: array<string, mixed>, class: array<string, mixed>, child: int}
     */
    private function classWithChild(): array
    {
        $teacher = $this->adult('teacher', 'Naledi');
        $parent  = $this->adult('parent');
        $class   = $this->body($this->api('post', 'primary/teacher/classes', ['name' => 'Grade 3B', 'grade' => 3], $teacher['token']));
        $child   = $this->child($parent['token']);

        $this->api('post', "primary/guardian/learners/{$child}/classes", ['code' => strtolower($class['join_code'])], $parent['token'])->assertStatus(201);

        return compact('teacher', 'parent', 'class', 'child');
    }

    public function testTeacherSeesObjectivesCompletedWorkAndAreasForPracticeForAuthorisedChildren(): void
    {
        $s = $this->classWithChild();
        $this->sync($this->childToken($s['parent']['token'], $s['child']), [
            $this->answer(self::LESSON, 'p1', 'sh'), $this->answer(self::LESSON, 'p1', 'th', 2, 1),
            $this->answer(self::LESSON, 'p2', ['o', 'sh', 'p']), $this->answer(self::LESSON, 'p2', ['sh', 'o', 'p'], 2, 1),
            $this->answer(self::LESSON, 'p3', 'fit'), $this->answer(self::LESSON, 'p3', 'fish', 2, 2),
            $this->answer(self::LESSON, 'p4', 'th'),
            $this->complete(self::LESSON),
        ])->assertStatus(200);

        $overview = $this->body($this->api('get', "primary/teacher/classes/{$s['class']['id']}", [], $s['teacher']['token']));
        $this->assertCount(1, $overview['learners']);

        $learner = $overview['learners'][0];
        $lesson  = array_column($learner['lessons'], null, 'lesson_id')[self::LESSON];

        $this->assertSame('Lulu', $learner['display_name']);
        $this->assertSame('more_practice', $lesson['status']);
        $this->assertStringContainsString('digraphs', $lesson['objective']);
        $this->assertSame([1, 4], [$lesson['first_try_correct'], $lesson['first_try_total']]);

        // Teacher view carries no guardian details, settings, devices or diagnostic wording.
        $raw = strtolower((string) $this->api('get', "primary/teacher/classes/{$s['class']['id']}/learners/{$s['child']}", [], $s['teacher']['token'])->response()->getBody());

        foreach (['guardian', 'email', 'settings', 'pin', 'device', 'dyslexi', 'adhd', 'disorder', 'diagnos', 'at risk', 'referral'] as $absent) {
            $this->assertStringNotContainsString($absent, $raw);
        }
    }

    public function testATeacherCannotSeeAnotherTeachersClassOrAChildOutsideTheirClass(): void
    {
        $s        = $this->classWithChild();
        $intruder = $this->adult('teacher');
        $own      = $this->body($this->api('post', 'primary/teacher/classes', ['name' => 'Mine', 'grade' => 3], $intruder['token']));

        $this->api('get', "primary/teacher/classes/{$s['class']['id']}", [], $intruder['token'])->assertStatus(404);
        $this->api('get', "primary/teacher/classes/{$s['class']['id']}/learners/{$s['child']}", [], $intruder['token'])->assertStatus(404);
        // Their own class id with someone else's child id.
        $this->api('get', "primary/teacher/classes/{$own['id']}/learners/{$s['child']}", [], $intruder['token'])->assertStatus(404);
        $this->api('delete', "primary/teacher/classes/{$s['class']['id']}", [], $intruder['token'])->assertStatus(404);
        $this->api('delete', "primary/teacher/classes/{$s['class']['id']}/learners/{$s['child']}", [], $intruder['token'])->assertStatus(404);

        $this->assertSame([$own['id']], array_column($this->body($this->api('get', 'primary/teacher/classes', [], $intruder['token'])), 'id'));
        // A teacher cannot add a child to a class; only the guardian can.
        $this->api('post', "primary/guardian/learners/{$s['child']}/classes", ['code' => $own['join_code']], $intruder['token'])->assertStatus(403);
    }

    public function testAccessEndsWhenTheGuardianRemovesTheChildOrWithdrawsConsent(): void
    {
        $s    = $this->classWithChild();
        $path = "primary/teacher/classes/{$s['class']['id']}/learners/{$s['child']}";
        $this->api('get', $path, [], $s['teacher']['token'])->assertStatus(200);

        $this->api('delete', "primary/guardian/learners/{$s['child']}/classes/{$s['class']['id']}", [], $s['parent']['token'])->assertStatus(200);
        $this->api('get', $path, [], $s['teacher']['token'])->assertStatus(404);
        $this->assertSame([], $this->body($this->api('get', "primary/teacher/classes/{$s['class']['id']}", [], $s['teacher']['token']))['learners']);

        // Rejoin, then withdraw consent: hidden again even though the membership row is active.
        $this->api('post', "primary/guardian/learners/{$s['child']}/classes", ['code' => $s['class']['join_code']], $s['parent']['token'])->assertStatus(201);
        $this->api('get', $path, [], $s['teacher']['token'])->assertStatus(200);
        $this->api('post', "primary/guardian/learners/{$s['child']}/consent/withdraw", [], $s['parent']['token'])->assertStatus(200);
        $this->api('get', $path, [], $s['teacher']['token'])->assertStatus(404);
        $this->assertSame(0, $this->body($this->api('get', 'primary/teacher/classes', [], $s['teacher']['token']))[0]['learner_count']);
    }

    public function testBadClassCodesGetOneGenericAnswer(): void
    {
        $parent = $this->adult('parent');
        $child  = $this->child($parent['token']);

        foreach (['', 'short', 'ZZZZZZZZ', "' OR 1=1 --", ['x']] as $code) {
            $this->api('post', "primary/guardian/learners/{$child}/classes", ['code' => $code], $parent['token'])->assertStatus(400);
        }
    }

    public function testGuardianCanSeeThatTheTeacherViewedTheirChild(): void
    {
        $s = $this->classWithChild();
        $this->api('get', "primary/teacher/classes/{$s['class']['id']}/learners/{$s['child']}", [], $s['teacher']['token'])->assertStatus(200);

        $log = $this->body($this->api('get', "primary/guardian/learners/{$s['child']}/access-log", [], $s['parent']['token']));
        $this->assertContains(['teacher', 'learner.view', false], array_map(static fn (array $r): array => [$r['role'], $r['action'], $r['you']], $log));
        $this->assertSame('Naledi', $this->body($this->api('get', "primary/guardian/learners/{$s['child']}", [], $s['parent']['token']))['classes'][0]['teacher_first_name']);
    }

    public function testRoleBoundariesOnTeacherAndAdminRoutes(): void
    {
        $s = $this->classWithChild();

        $this->api('get', 'primary/teacher/classes', [], $s['parent']['token'])->assertStatus(403);
        $this->api('post', 'primary/teacher/classes', ['name' => 'x', 'grade' => 3], $this->student()['token'])->assertStatus(403);
        $this->api('post', 'primary/teacher/classes', ['name' => '', 'grade' => 3], $s['teacher']['token'])->assertStatus(422);
        $this->api('post', 'primary/teacher/classes', ['name' => 'x', 'grade' => 12], $s['teacher']['token'])->assertStatus(422);

        foreach ([$s['parent']['token'], $s['teacher']['token'], $this->student()['token']] as $token) {
            $this->api('get', 'primary/admin/overview', [], $token)->assertStatus(403);
        }

        $this->api('get', 'primary/admin/overview')->assertStatus(401);
    }

    public function testAdminSeesCountsContentStatusAndTrailButNoChildData(): void
    {
        $s     = $this->classWithChild();
        $admin = $this->adult('admin');
        $this->sync($this->childToken($s['parent']['token'], $s['child']), [$this->answer(self::LESSON, 'p1', 'th')])->assertStatus(200);

        $response = $this->api('get', 'primary/admin/overview', [], $admin['token']);
        $response->assertStatus(200);
        $body = $this->body($response);
        $raw  = (string) $response->response()->getBody();

        $this->assertGreaterThanOrEqual(1, $body['counts']['child_profiles']);
        $this->assertCount(8, $body['content']);
        $this->assertSame('draft', $body['content'][0]['review']['status']);
        $this->assertStringNotContainsString('Lulu', $raw);
        $this->assertStringNotContainsString('"response"', $raw);
        $this->assertSame('admin.overview', $body['access_log'][0]['action'], 'the admin\'s own view is on the trail');

        // Admins have no route into a child's profile or practice.
        $this->api('get', "primary/guardian/learners/{$s['child']}/activity", [], $admin['token'])->assertStatus(403);
        $this->api('get', "primary/teacher/classes/{$s['class']['id']}", [], $admin['token'])->assertStatus(403);
    }
}
