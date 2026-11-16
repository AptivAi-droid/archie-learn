<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\ApiException;
use App\Libraries\Format;
use App\Libraries\InputValidator;
use App\Models\Primary\PrimaryAccessLogModel;
use App\Models\Primary\PrimaryAttemptModel;
use App\Models\Primary\PrimaryClassMemberModel;
use App\Models\Primary\PrimaryClassModel;
use App\Models\Primary\PrimaryConsentModel;
use App\Models\Primary\PrimaryLearnerModel;
use App\Models\Primary\PrimaryLearnerSessionModel;
use App\Models\ProfileModel;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Primary;

/**
 * Everything a guardian can do for the children they manage: create a profile with consent,
 * change settings, hand a device over, see activity, add the child to a class, withdraw
 * consent, download the data and delete it.
 *
 * Every method takes the guardian's id from the verified token and loads the child through
 * owned(), so one adult can never reach another family's child by changing an id.
 */
class GuardianService
{
    public const AVATARS = ['sun', 'moon', 'star', 'leaf', 'wave', 'hill', 'kite', 'drum'];

    /**
     * @param ContentRepository     $content  Lesson files
     * @param LearnerSessionService $sessions Device sessions
     * @param ProgressService       $progress Activity summaries
     */
    public function __construct(
        private readonly ContentRepository $content = new ContentRepository(),
        private readonly LearnerSessionService $sessions = new LearnerSessionService(),
        private readonly ProgressService $progress = new ProgressService(),
    ) {
    }

    /**
     * The consent notice a guardian must accept (current version).
     *
     * @return array<string, mixed>
     */
    public function consentNotice(): array
    {
        $notice = json_decode((string) file_get_contents(config(Primary::class)->contentPath . '/consent-notice.en.json'), true);

        return is_array($notice) ? $notice : [];
    }

    /**
     * Children managed by this guardian.
     *
     * @param int $guardianId Verified user id
     * @return list<array<string, mixed>>
     */
    public function learners(int $guardianId): array
    {
        $rows = model(PrimaryLearnerModel::class)->where('guardian_id', $guardianId)->orderBy('id', 'ASC')->findAll();

        return array_map(fn (array $row): array => $this->present($row), $rows);
    }

    /**
     * Creates a child profile. Consent for the current notice version is required in the
     * same request; without it nothing is stored.
     *
     * @param int                  $guardianId Verified user id
     * @param array<string, mixed> $input      { display_name, grade, avatar?, pin?, consent: { version, authority_confirmed, accepted } }
     * @return array<string, mixed> The new profile
     * @throws ApiException 422 invalid input or consent missing, 409 too many profiles
     */
    public function create(int $guardianId, array $input): array
    {
        $config = config(Primary::class);
        $name   = $this->cleanName($input['display_name'] ?? null);
        $this->checkGradeAndAvatar($input);
        $consent = is_array($input['consent'] ?? null) ? $input['consent'] : [];

        if (($consent['version'] ?? null) !== $config->consentVersion
            || ($consent['authority_confirmed'] ?? null) !== true || ($consent['accepted'] ?? null) !== true) {
            throw new ApiException('Please read the permission notice and tick both boxes before creating a profile.', 422, ['consent' => 'Permission is required.']);
        }

        $model = model(PrimaryLearnerModel::class);

        if ($model->where('guardian_id', $guardianId)->countAllResults() >= $config->maxLearnersPerGuardian) {
            throw new ApiException('You have reached the number of child profiles one adult can manage.', 409);
        }

        $id = $model->insert([
            'guardian_id'  => $guardianId,
            'display_name' => $name,
            'grade'        => (int) $input['grade'],
            'avatar'       => (string) ($input['avatar'] ?? 'sun'),
            'language'     => 'en',
            'settings'     => json_encode(LearnerSettings::DEFAULTS),
        ] + $this->pinFields($input['pin'] ?? null), true);

        if ($id === false) {
            throw ApiException::validation($model->errors());
        }

        $this->recordConsent((int) $id, $guardianId);
        AccessLog::record($guardianId, 'parent', (int) $id, 'profile.create');

        return $this->present($model->find($id));
    }

    /**
     * One child with consent state, live devices and classes.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return array<string, mixed>
     * @throws ApiException 404 when the child is not this guardian's
     */
    public function detail(int $guardianId, int $learnerId): array
    {
        $row     = $this->owned($guardianId, $learnerId);
        $devices = model(PrimaryLearnerSessionModel::class)
            ->where('learner_id', $learnerId)->where('revoked_at', null)->where('expires_at >', Format::now())
            ->orderBy('id', 'DESC')->findAll();
        $classes = model(PrimaryClassMemberModel::class)
            ->select('primary_classes.id, primary_classes.name, primary_classes.grade, profiles.first_name AS teacher_first_name')
            ->join('primary_classes', 'primary_classes.id = primary_class_members.class_id')
            ->join('profiles', 'profiles.user_id = primary_classes.teacher_id', 'left')
            ->where('primary_class_members.learner_id', $learnerId)->where('primary_class_members.status', 'active')
            ->findAll();

        return $this->present($row) + [
            'devices' => array_map(static fn (array $d): array => [
                'label'        => $d['device_label'],
                'started_at'   => Format::iso($d['created_at']),
                'last_used_at' => Format::iso($d['last_used_at']),
                'expires_at'   => Format::iso($d['expires_at']),
            ], $devices),
            'classes' => array_map(static fn (array $c): array => [
                'id' => (int) $c['id'], 'name' => $c['name'], 'grade' => (int) $c['grade'], 'teacher_first_name' => $c['teacher_first_name'],
            ], $classes),
        ];
    }

    /**
     * Updates nickname, grade, avatar, settings or PIN.
     *
     * @param int                  $guardianId Verified user id
     * @param int                  $learnerId  Child id
     * @param array<string, mixed> $input      Any of { display_name, grade, avatar, settings, pin }
     * @return array<string, mixed> Updated profile
     * @throws ApiException 404 not yours, 422 invalid
     */
    public function update(int $guardianId, int $learnerId, array $input): array
    {
        $row    = $this->owned($guardianId, $learnerId);
        $change = [];

        if (array_key_exists('display_name', $input)) {
            $change['display_name'] = $this->cleanName($input['display_name']);
        }

        $this->checkGradeAndAvatar($input + ['grade' => $row['grade']]);

        foreach (['grade', 'avatar'] as $key) {
            if (array_key_exists($key, $input)) {
                $change[$key] = $key === 'grade' ? (int) $input[$key] : (string) $input[$key];
            }
        }

        if (array_key_exists('settings', $input)) {
            $change['settings'] = json_encode(LearnerSettings::apply(LearnerSettings::decode($row['settings']), $input['settings'], true));
        }

        if (array_key_exists('pin', $input)) {
            $change += $this->pinFields($input['pin'], true);
        }

        if ($change !== []) {
            model(PrimaryLearnerModel::class)->update($learnerId, $change);
            AccessLog::record($guardianId, 'parent', $learnerId, 'profile.update');
        }

        return $this->present(model(PrimaryLearnerModel::class)->find($learnerId));
    }

    /**
     * Withdraws consent: the child's sessions stop at once and no new activity is accepted.
     * Existing data stays until the guardian deletes it or consents again.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return array<string, mixed> Updated profile
     */
    public function withdrawConsent(int $guardianId, int $learnerId): array
    {
        $row     = $this->owned($guardianId, $learnerId);
        $model   = model(PrimaryConsentModel::class);
        $current = $model->where('learner_id', $learnerId)->where('withdrawn_at', null)->findColumn('id') ?? [];

        foreach ($current as $id) {
            $model->update((int) $id, ['withdrawn_at' => Format::now()]);
        }

        $this->sessions->revokeAll($learnerId);
        AccessLog::record($guardianId, 'parent', $learnerId, 'consent.withdraw');

        return $this->present($row);
    }

    /**
     * Gives consent again (after withdrawal or a new notice version).
     *
     * @param int                  $guardianId Verified user id
     * @param int                  $learnerId  Child id
     * @param array<string, mixed> $input      { version, authority_confirmed, accepted }
     * @return array<string, mixed> Updated profile
     * @throws ApiException 422 when the boxes are not ticked or the version is stale
     */
    public function grantConsent(int $guardianId, int $learnerId, array $input): array
    {
        $row = $this->owned($guardianId, $learnerId);

        if (($input['version'] ?? null) !== config(Primary::class)->consentVersion
            || ($input['authority_confirmed'] ?? null) !== true || ($input['accepted'] ?? null) !== true) {
            throw new ApiException('Please read the permission notice and tick both boxes.', 422, ['consent' => 'Permission is required.']);
        }

        if (! LearnerSessionService::consentActive($learnerId)) {
            $this->recordConsent($learnerId, $guardianId);
            AccessLog::record($guardianId, 'parent', $learnerId, 'consent.grant');
        }

        return $this->present($row);
    }

    /**
     * Hands a device to the child: returns a child-only session token.
     *
     * @param int                  $guardianId Verified user id
     * @param int                  $learnerId  Child id
     * @param array<string, mixed> $input      { device_label? }
     * @return array<string, mixed> { token, expires_at, learner, pin }
     * @throws ApiException 404 not yours, 403 consent not active
     */
    public function startSession(int $guardianId, int $learnerId, array $input): array
    {
        $row = $this->owned($guardianId, $learnerId);

        if (! LearnerSessionService::consentActive($learnerId)) {
            throw new ApiException('Permission is needed before this child can use the app.', 403, [], ['code' => 'CONSENT_REQUIRED']);
        }

        InputValidator::check($input, ['device_label' => 'permit_empty|max_length[40]']);
        $label = InputValidator::optionalString($input, 'device_label');
        AccessLog::record($guardianId, 'parent', $learnerId, 'session.start');

        return $this->sessions->issue($learnerId, $label) + [
            'learner' => LearnerService::presentForChild($row),
            // Lets the device check the sibling-privacy PIN while offline. See docs: this is a
            // privacy latch between children sharing a device, not a security control.
            'pin' => $row['pin_hash'] === null ? null : ['salt' => $row['pin_salt'], 'hash' => $row['pin_hash'], 'iterations' => self::PIN_ITERATIONS],
        ];
    }

    /**
     * Signs the child out of every device.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return int Sessions ended
     */
    public function revokeSessions(int $guardianId, int $learnerId): int
    {
        $this->owned($guardianId, $learnerId);
        AccessLog::record($guardianId, 'parent', $learnerId, 'session.revoke_all');

        return $this->sessions->revokeAll($learnerId);
    }

    /**
     * What the child has practised, in plain terms.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return array<string, mixed>
     */
    public function activity(int $guardianId, int $learnerId): array
    {
        $row = $this->owned($guardianId, $learnerId);
        AccessLog::record($guardianId, 'parent', $learnerId, 'activity.view');

        return ['learner' => $this->present($row)] + $this->progress->summary(
            $learnerId,
            $this->content->forLearner((int) $row['grade'], (string) $row['language'], config(Primary::class)->requireReviewedContent),
        );
    }

    /**
     * Adds the child to a teacher's class using the class code (the guardian's consent to
     * share practice information with that teacher).
     *
     * @param int                  $guardianId Verified user id
     * @param int                  $learnerId  Child id
     * @param array<string, mixed> $input      { code }
     * @return array<string, mixed> { class }
     * @throws ApiException 400 bad code (one generic message), 403 consent not active
     */
    public function joinClass(int $guardianId, int $learnerId, array $input): array
    {
        $this->owned($guardianId, $learnerId);

        if (! LearnerSessionService::consentActive($learnerId)) {
            throw new ApiException('Permission is needed before this child can join a class.', 403, [], ['code' => 'CONSENT_REQUIRED']);
        }

        $code  = strtoupper(trim(is_string($input['code'] ?? null) ? $input['code'] : ''));
        $class = preg_match('/^[A-Z0-9]{8}$/', $code) === 1 ? model(PrimaryClassModel::class)->where('join_code', $code)->first() : null;

        if ($class === null) {
            throw new ApiException("That class code didn't work. Check it with the teacher.", 400);
        }

        $members  = model(PrimaryClassMemberModel::class);
        $existing = $members->where('class_id', $class['id'])->where('learner_id', $learnerId)->first();

        if ($existing === null) {
            $members->insert(['class_id' => $class['id'], 'learner_id' => $learnerId, 'guardian_id' => $guardianId, 'status' => 'active']);
        } elseif ($existing['status'] !== 'active') {
            $members->update((int) $existing['id'], ['status' => 'active', 'revoked_at' => null, 'guardian_id' => $guardianId]);
        }

        AccessLog::record($guardianId, 'parent', $learnerId, 'class.join');

        return ['class' => ['id' => (int) $class['id'], 'name' => $class['name'], 'grade' => (int) $class['grade']]];
    }

    /**
     * Removes the child from a class. The teacher loses access immediately.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @param int $classId    Class id
     * @throws ApiException 404 when the child is not in that class
     */
    public function leaveClass(int $guardianId, int $learnerId, int $classId): void
    {
        $this->owned($guardianId, $learnerId);
        $members = model(PrimaryClassMemberModel::class);
        $row     = $members->where('class_id', $classId)->where('learner_id', $learnerId)->where('status', 'active')->first();

        if ($row === null) {
            throw new ApiException('Not found.', 404);
        }

        $members->update((int) $row['id'], ['status' => 'revoked', 'revoked_at' => Format::now()]);
        AccessLog::record($guardianId, 'parent', $learnerId, 'class.leave');
    }

    /**
     * Everything stored about the child, for the guardian to keep or check.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return array<string, mixed>
     */
    public function export(int $guardianId, int $learnerId): array
    {
        $detail = $this->detail($guardianId, $learnerId);
        AccessLog::record($guardianId, 'parent', $learnerId, 'data.export');

        $attempts = model(PrimaryAttemptModel::class)->where('learner_id', $learnerId)->orderBy('id', 'ASC')->findAll();
        $consents = model(PrimaryConsentModel::class)->where('learner_id', $learnerId)->orderBy('id', 'ASC')->findAll();

        return [
            'exported_at' => Format::iso(Format::now()),
            'profile'     => $detail,
            'consents'    => array_map(static fn (array $c): array => [
                'version' => $c['consent_version'], 'purposes' => Format::jsonArray($c['purposes']),
                'granted_at' => Format::iso($c['granted_at']), 'withdrawn_at' => Format::iso($c['withdrawn_at']),
            ], $consents),
            'practice' => array_map(static fn (array $a): array => [
                'kind' => $a['kind'], 'lesson_id' => $a['lesson_id'], 'lesson_version' => (int) $a['lesson_version'],
                'item_id' => $a['item_id'], 'attempt' => (int) $a['attempt_no'], 'response' => $a['response'] === null ? null : json_decode($a['response'], true),
                'correct' => $a['is_correct'] === null ? null : (int) $a['is_correct'] === 1, 'hints_opened' => (int) $a['hints_used'],
                'at' => Format::iso($a['client_at']),
            ], $attempts),
            'who_viewed' => $this->accessLog($guardianId, $learnerId),
        ];
    }

    /**
     * Who viewed or changed this child's data, newest first (last 100).
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return list<array<string, mixed>>
     */
    public function accessLog(int $guardianId, int $learnerId): array
    {
        $this->owned($guardianId, $learnerId);
        $rows = model(PrimaryAccessLogModel::class)->where('learner_id', $learnerId)->orderBy('id', 'DESC')->findAll(100);

        return array_map(static fn (array $r): array => [
            'role' => $r['actor_role'], 'you' => (int) $r['actor_id'] === $guardianId, 'action' => $r['action'], 'at' => Format::iso($r['created_at']),
        ], $rows);
    }

    /**
     * Permanently deletes the child's profile, practice history, sessions, consents and class
     * links. Requires the word DELETE so it cannot happen by accident.
     *
     * @param int                  $guardianId Verified user id
     * @param int                  $learnerId  Child id
     * @param array<string, mixed> $input      { confirm: "DELETE" }
     * @throws ApiException 404 not yours, 422 not confirmed
     */
    public function delete(int $guardianId, int $learnerId, array $input): void
    {
        $this->owned($guardianId, $learnerId);

        if (($input['confirm'] ?? null) !== 'DELETE') {
            throw new ApiException('Type DELETE to confirm.', 422, ['confirm' => 'Type DELETE to confirm.']);
        }

        // Child rows (attempts, sessions, consents, memberships) go with the profile through
        // ON DELETE CASCADE. The audit_log row for this delete holds no nickname.
        model(PrimaryLearnerModel::class)->delete($learnerId);
        AccessLog::record($guardianId, 'parent', $learnerId, 'profile.delete');
    }

    public const PIN_ITERATIONS = 100000;

    /**
     * Loads a child only if this guardian manages them. Missing and not-yours look the same
     * (404) so ids cannot be probed.
     *
     * @param int $guardianId Verified user id
     * @param int $learnerId  Child id
     * @return array<string, mixed> primary_learners row
     * @throws ApiException 404
     */
    private function owned(int $guardianId, int $learnerId): array
    {
        $row = model(PrimaryLearnerModel::class)->where('guardian_id', $guardianId)->find($learnerId);

        if ($row === null) {
            throw new ApiException('Not found.', 404);
        }

        return $row;
    }

    /**
     * @param int $learnerId  Child id
     * @param int $guardianId Verified user id
     */
    private function recordConsent(int $learnerId, int $guardianId): void
    {
        $request = service('request');
        $notice  = $this->consentNotice();

        model(PrimaryConsentModel::class)->insert([
            'learner_id'          => $learnerId,
            'guardian_id'         => $guardianId,
            'consent_version'     => config(Primary::class)->consentVersion,
            'purposes'            => json_encode(array_column($notice['purposes'] ?? [], 'key')),
            'authority_confirmed' => 1,
            'granted_at'          => Format::now(),
            'ip_address'          => $request instanceof IncomingRequest ? $request->getIPAddress() : null,
        ]);
    }

    /**
     * A nickname: letters, spaces, hyphen, apostrophe. Digits and symbols are refused so an
     * email address, phone number or ID number cannot be stored by mistake.
     *
     * @param mixed $value Raw input
     * @throws ApiException 422
     */
    private function cleanName(mixed $value): string
    {
        $name = is_string($value) ? Format::cleanText($value) : '';

        if (preg_match("/^\\p{L}[\\p{L} '\\-]{0,29}$/u", $name) !== 1) {
            throw new ApiException('Use a first name or nickname with letters only (up to 30).', 422, ['display_name' => 'Letters only, up to 30.']);
        }

        return $name;
    }

    /**
     * @param array<string, mixed> $input Request body
     * @throws ApiException 422
     */
    private function checkGradeAndAvatar(array $input): void
    {
        $config = config(Primary::class);
        InputValidator::check($input, [
            'grade'  => "required|is_natural_no_zero|greater_than_equal_to[{$config->minGrade}]|less_than_equal_to[{$config->maxGrade}]",
            'avatar' => 'permit_empty|in_list[' . implode(',', self::AVATARS) . ']',
        ], ['grade' => ['required' => 'Choose a grade from 1 to 7.']]);
    }

    /**
     * Hashes an optional 4-digit PIN. Empty string or null clears it (when $allowClear).
     *
     * @param mixed $pin        Raw input
     * @param bool  $allowClear Whether an empty value clears the PIN
     * @return array<string, string|null>
     * @throws ApiException 422
     */
    private function pinFields(mixed $pin, bool $allowClear = false): array
    {
        if ($pin === null || $pin === '') {
            return $allowClear ? ['pin_salt' => null, 'pin_hash' => null] : [];
        }

        if (! is_string($pin) || preg_match('/^\d{4}$/', $pin) !== 1) {
            throw new ApiException('A PIN is 4 numbers.', 422, ['pin' => 'A PIN is 4 numbers.']);
        }

        $salt = bin2hex(random_bytes(16));

        return ['pin_salt' => $salt, 'pin_hash' => hash_pbkdf2('sha256', $pin, $salt, self::PIN_ITERATIONS, 64)];
    }

    /**
     * Guardian-facing view of a child row.
     *
     * @param array<string, mixed> $row primary_learners row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $consent = model(PrimaryConsentModel::class)->where('learner_id', $row['id'])->orderBy('id', 'DESC')->first();
        $current = config(Primary::class)->consentVersion;
        $state   = $consent === null || $consent['withdrawn_at'] !== null ? 'withdrawn'
            : ($consent['consent_version'] === $current ? 'active' : 'needs_renewal');

        return [
            'id'           => (int) $row['id'],
            'display_name' => $row['display_name'],
            'grade'        => (int) $row['grade'],
            'avatar'       => $row['avatar'],
            'language'     => $row['language'],
            'settings'     => LearnerSettings::decode($row['settings']),
            'has_pin'      => $row['pin_hash'] !== null,
            'consent'      => [
                'state'        => $state,
                'version'      => $consent['consent_version'] ?? null,
                'granted_at'   => Format::iso($consent['granted_at'] ?? null),
                'withdrawn_at' => Format::iso($consent['withdrawn_at'] ?? null),
            ],
            'has_content'  => $this->content->forLearner((int) $row['grade'], (string) $row['language'], false) !== [],
            'created_at'   => Format::iso($row['created_at']),
        ];
    }
}
