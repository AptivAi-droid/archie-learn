<?php

declare(strict_types=1);

namespace Tests\Feature\Primary;

use App\Models\Primary\PrimaryAccessLogModel;
use Config\Database;
use Config\Primary;
use LogicException;
use Tests\Support\PrimaryTestCase;

/**
 * Guardian journeys: consent states, data minimisation, cross-family access attempts,
 * role escalation, export and deletion.
 *
 * @internal
 */
final class PrimaryGuardianTest extends PrimaryTestCase
{
    public function testProfileCannotBeCreatedWithoutConsentAndAuthority(): void
    {
        $parent = $this->adult('parent');
        $base   = ['display_name' => 'Lulu', 'grade' => 3];

        $this->api('post', 'primary/guardian/learners', $base, $parent['token'])->assertStatus(422);
        $this->api('post', 'primary/guardian/learners', $base + ['consent' => ['version' => 'old', 'authority_confirmed' => true, 'accepted' => true]], $parent['token'])->assertStatus(422);
        $this->api('post', 'primary/guardian/learners', $base + ['consent' => ['authority_confirmed' => false] + $this->consent()], $parent['token'])->assertStatus(422);
        // "true" as a string is not a tick.
        $this->api('post', 'primary/guardian/learners', $base + ['consent' => ['accepted' => 'true'] + $this->consent()], $parent['token'])->assertStatus(422);

        $this->assertSame(0, Database::connect()->table('primary_learners')->where('guardian_id', $parent['id'])->countAllResults());

        $created = $this->body($this->api('post', 'primary/guardian/learners', $base + ['consent' => $this->consent()], $parent['token']));
        $this->assertSame('active', $created['consent']['state']);
        $this->assertSame(config(Primary::class)->consentVersion, $created['consent']['version']);
        $this->assertNotNull($created['consent']['granted_at']);
    }

    public function testNicknameRefusesEmailsNumbersAndMarkup(): void
    {
        $parent = $this->adult('parent');

        foreach (['lulu@example.com', '0821234567', 'Lulu 2015', '<b>Lulu</b>!', '', str_repeat('a', 31)] as $bad) {
            $this->api('post', 'primary/guardian/learners', ['display_name' => $bad, 'grade' => 3, 'consent' => $this->consent()], $parent['token'])
                ->assertStatus(422);
        }

        foreach ([0, 8, 'three'] as $grade) {
            $this->api('post', 'primary/guardian/learners', ['display_name' => 'Lulu', 'grade' => $grade, 'consent' => $this->consent()], $parent['token'])
                ->assertStatus(422);
        }

        $this->child($parent['token'], ['display_name' => "Nomvula-Rose O'Neil"]);
    }

    public function testNoSensitiveFieldsAreAcceptedOrStored(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token'], ['surname' => 'Dlamini', 'dob' => '2017-01-01', 'diagnosis' => 'x', 'school' => 'y', 'photo' => 'z']);
        $row    = Database::connect()->table('primary_learners')->where('id', $id)->get()->getRowArray();

        $this->assertSame(
            ['avatar', 'created_at', 'display_name', 'grade', 'guardian_id', 'id', 'language', 'pin_hash', 'pin_salt', 'settings', 'updated_at'],
            (static function (array $k): array { sort($k); return $k; })(array_keys($row)),
        );
    }

    public function testOnlyParentsCanManageProfiles(): void
    {
        $payload = ['display_name' => 'Lulu', 'grade' => 3, 'consent' => $this->consent()];

        $this->api('post', 'primary/guardian/learners', $payload)->assertStatus(401);
        $this->api('post', 'primary/guardian/learners', $payload, 'not-a-token')->assertStatus(401);
        $this->api('post', 'primary/guardian/learners', $payload, $this->student()['token'])->assertStatus(403);
        $this->api('post', 'primary/guardian/learners', $payload, $this->adult('teacher')['token'])->assertStatus(403);
        $this->api('post', 'primary/guardian/learners', $payload, $this->adult('admin')['token'])->assertStatus(403);
    }

    public function testAnotherFamilyCannotReachAChildByChangingTheId(): void
    {
        $mine   = $this->adult('parent');
        $other  = $this->adult('parent');
        $id     = $this->child($mine['token']);
        $t      = $other['token'];

        $this->api('get', "primary/guardian/learners/{$id}", [], $t)->assertStatus(404);
        $this->api('put', "primary/guardian/learners/{$id}", ['display_name' => 'Hacked'], $t)->assertStatus(404);
        $this->api('get', "primary/guardian/learners/{$id}/activity", [], $t)->assertStatus(404);
        $this->api('get', "primary/guardian/learners/{$id}/export", [], $t)->assertStatus(404);
        $this->api('get', "primary/guardian/learners/{$id}/access-log", [], $t)->assertStatus(404);
        $this->api('post', "primary/guardian/learners/{$id}/sessions", [], $t)->assertStatus(404);
        $this->api('delete', "primary/guardian/learners/{$id}/sessions", [], $t)->assertStatus(404);
        $this->api('post', "primary/guardian/learners/{$id}/consent/withdraw", [], $t)->assertStatus(404);
        $this->api('post', "primary/guardian/learners/{$id}/consent/grant", $this->consent(), $t)->assertStatus(404);
        $this->api('post', "primary/guardian/learners/{$id}/classes", ['code' => 'ABCDEFGH'], $t)->assertStatus(404);
        $this->api('delete', "primary/guardian/learners/{$id}", ['confirm' => 'DELETE'], $t)->assertStatus(404);

        // Nothing changed, and the other parent's own list is empty.
        $this->assertSame('Lulu', $this->body($this->api('get', "primary/guardian/learners/{$id}", [], $mine['token']))['display_name']);
        $this->assertSame([], $this->body($this->api('get', 'primary/guardian/learners', [], $t)));
    }

    public function testGuardianIdInTheBodyIsIgnored(): void
    {
        $mine  = $this->adult('parent');
        $other = $this->adult('parent');
        $id    = $this->child($mine['token'], ['guardian_id' => $other['id']]);
        $this->api('put', "primary/guardian/learners/{$id}", ['guardian_id' => $other['id'], 'avatar' => 'kite'], $mine['token'])->assertStatus(200);

        $this->assertSame($mine['id'], (int) Database::connect()->table('primary_learners')->where('id', $id)->get()->getRow('guardian_id'));
    }

    public function testWithdrawingConsentStopsSessionsAtOnceAndGrantingRestoresAccess(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token']);
        $token  = $this->childToken($parent['token'], $id);
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(200);

        $state = $this->body($this->api('post', "primary/guardian/learners/{$id}/consent/withdraw", [], $parent['token']));
        $this->assertSame('withdrawn', $state['consent']['state']);

        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
        $this->sync($token, [$this->answer('en-g3-read-01-digraphs', 'p1', 'th')])->assertStatus(401);
        $this->api('post', "primary/guardian/learners/{$id}/sessions", [], $parent['token'])->assertStatus(403);
        $this->assertSame(0, Database::connect()->table('primary_attempts')->where('learner_id', $id)->countAllResults());

        $this->api('post', "primary/guardian/learners/{$id}/consent/grant", ['accepted' => false] + $this->consent(), $parent['token'])->assertStatus(422);
        $this->api('post', "primary/guardian/learners/{$id}/consent/grant", $this->consent(), $parent['token'])->assertStatus(200);

        // The old token stays dead; a fresh hand-over works.
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
        $this->api('get', 'primary/learner/me', [], $this->childToken($parent['token'], $id))->assertStatus(200);
    }

    public function testANewNoticeVersionBlocksTheChildUntilTheGuardianAgreesAgain(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token']);
        $token  = $this->childToken($parent['token'], $id);

        config(Primary::class)->consentVersion = '2027-01-v2';

        $blocked = $this->api('get', 'primary/learner/me', [], $token);
        $blocked->assertStatus(403);
        $this->assertSame('CONSENT_REQUIRED', $this->body($blocked)['code']);
        $this->assertSame('needs_renewal', $this->body($this->api('get', "primary/guardian/learners/{$id}", [], $parent['token']))['consent']['state']);

        $this->api('post', "primary/guardian/learners/{$id}/consent/grant", $this->consent(), $parent['token'])->assertStatus(200);
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(200);
    }

    public function testLostDeviceGuardianSignsTheChildOutEverywhere(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token']);
        $a      = $this->childToken($parent['token'], $id);
        $b      = $this->childToken($parent['token'], $id);

        $this->assertCount(2, $this->body($this->api('get', "primary/guardian/learners/{$id}", [], $parent['token']))['devices']);
        $this->assertSame(2, $this->body($this->api('delete', "primary/guardian/learners/{$id}/sessions", [], $parent['token']))['ended']);

        $this->api('get', 'primary/learner/me', [], $a)->assertStatus(401);
        $this->api('get', 'primary/learner/me', [], $b)->assertStatus(401);
    }

    public function testBanningTheGuardianAccountStopsTheChildSessionToo(): void
    {
        $parent = $this->adult('parent');
        $token  = $this->childToken($parent['token'], $this->child($parent['token']));
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(200);

        auth()->getProvider()->findById($parent['id'])->ban('test');
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
        $this->sync($token, [])->assertStatus(401);
    }

    public function testSessionTokenIsStoredOnlyAsAHashAndExpires(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token']);
        $token  = $this->childToken($parent['token'], $id);
        $db     = Database::connect();
        $row    = $db->table('primary_learner_sessions')->where('learner_id', $id)->get()->getRowArray();

        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertStringNotContainsString($token, json_encode($db->table('audit_log')->get()->getResultArray()));

        $db->table('primary_learner_sessions')->where('id', $row['id'])->update(['expires_at' => '2020-01-01 00:00:00']);
        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
    }

    public function testPinIsHashedAndOnlyFourDigits(): void
    {
        $parent = $this->adult('parent');
        $this->api('post', 'primary/guardian/learners', ['display_name' => 'Lulu', 'grade' => 3, 'pin' => '12ab', 'consent' => $this->consent()], $parent['token'])->assertStatus(422);

        $id      = $this->child($parent['token'], ['pin' => '4821']);
        $session = $this->body($this->api('post', "primary/guardian/learners/{$id}/sessions", [], $parent['token']));

        $this->assertSame(hash_pbkdf2('sha256', '4821', $session['pin']['salt'], $session['pin']['iterations'], 64), $session['pin']['hash']);
        $this->assertStringNotContainsString('4821', json_encode(Database::connect()->table('primary_learners')->where('id', $id)->get()->getRowArray()));

        $this->assertFalse($this->body($this->api('put', "primary/guardian/learners/{$id}", ['pin' => ''], $parent['token']))['has_pin']);
    }

    public function testExportReturnsEverythingHeldAboutTheChild(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token']);
        $this->sync($this->childToken($parent['token'], $id), [$this->answer('en-g3-math-03-add-subtract', 'p1', '84')])->assertStatus(200);

        $export = $this->body($this->api('get', "primary/guardian/learners/{$id}/export", [], $parent['token']));

        $this->assertSame('Lulu', $export['profile']['display_name']);
        $this->assertCount(1, $export['consents']);
        $this->assertSame('84', $export['practice'][0]['response']);
        $this->assertTrue($export['practice'][0]['correct']);
        $this->assertContains('data.export', array_column($export['who_viewed'], 'action'));
    }

    public function testDeletionNeedsConfirmationRemovesEverythingAndLeavesNoNameInTheAuditTrail(): void
    {
        $parent = $this->adult('parent');
        $id     = $this->child($parent['token'], ['display_name' => 'Zanzibarina']);
        $token  = $this->childToken($parent['token'], $id);
        $this->sync($token, [$this->answer('en-g3-math-03-add-subtract', 'p1', '84')])->assertStatus(200);
        $this->api('put', "primary/guardian/learners/{$id}", ['display_name' => 'Zanzibarina'], $parent['token']);

        $this->api('delete', "primary/guardian/learners/{$id}", [], $parent['token'])->assertStatus(422);
        $this->api('delete', "primary/guardian/learners/{$id}", ['confirm' => 'delete'], $parent['token'])->assertStatus(422);
        $this->api('delete', "primary/guardian/learners/{$id}", ['confirm' => 'DELETE'], $parent['token'])->assertStatus(200);

        $db = Database::connect();

        foreach (['primary_learners' => 'id', 'primary_attempts' => 'learner_id', 'primary_consents' => 'learner_id', 'primary_learner_sessions' => 'learner_id'] as $table => $column) {
            $this->assertSame(0, $db->table($table)->where($column, $id)->countAllResults(), $table);
        }

        $this->api('get', 'primary/learner/me', [], $token)->assertStatus(401);
        $this->api('get', "primary/guardian/learners/{$id}", [], $parent['token'])->assertStatus(404);

        // The undeletable trails record that a deletion happened, without the child's name.
        $this->assertSame(1, $db->table('audit_log')->where(['table_name' => 'primary_learners', 'record_id' => (string) $id, 'action' => 'delete'])->countAllResults());
        $this->assertStringNotContainsString('Zanzibarina', json_encode($db->table('audit_log')->get()->getResultArray()));
        $this->assertStringNotContainsString('Zanzibarina', json_encode($db->table('primary_access_log')->get()->getResultArray()));
    }

    public function testProfileLimitPerGuardian(): void
    {
        $parent = $this->adult('parent');
        config(Primary::class)->maxLearnersPerGuardian = 2;
        $this->child($parent['token']);
        $this->child($parent['token']);

        $this->api('post', 'primary/guardian/learners', ['display_name' => 'Third', 'grade' => 3, 'consent' => $this->consent()], $parent['token'])->assertStatus(409);
    }

    public function testAccessLogCannotBeChangedOrDeleted(): void
    {
        $model = model(PrimaryAccessLogModel::class);
        $model->record(['actor_id' => 1, 'actor_role' => 'system', 'action' => 'test.entry']);

        foreach ([fn () => $model->update(1, ['action' => 'x']), fn () => $model->delete(1), fn () => $model->replace(['id' => 1])] as $attempt) {
            try {
                $attempt();
                $this->fail('primary_access_log accepted a mutation');
            } catch (LogicException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }
    }
}
