<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\ApiException;
use App\Libraries\Format;
use App\Models\Primary\PrimaryConsentModel;
use App\Models\Primary\PrimaryLearnerModel;
use App\Models\Primary\PrimaryLearnerSessionModel;
use App\Models\ProfileModel;
use Config\Database;
use Config\Primary;

/**
 * Child device sessions.
 *
 * A child never has a password or an email address. The guardian signs in, hands the device
 * over, and the server issues a token that can do exactly one thing: learn as that one
 * child. The token is random, stored only as a SHA-256 hash, expires, and stops working the
 * moment the guardian revokes it, withdraws consent or deletes the profile.
 */
class LearnerSessionService
{
    public const TOKEN_PREFIX = 'alp_';

    /**
     * Issues a session token for a child.
     *
     * @param int         $learnerId   Child id (ownership already checked by the caller)
     * @param string|null $deviceLabel Optional label such as "Home tablet"
     * @return array{token: string, expires_at: string}
     */
    public function issue(int $learnerId, ?string $deviceLabel): array
    {
        $raw     = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
        $expires = Format::now('+' . config(Primary::class)->learnerSessionDays . ' days');

        model(PrimaryLearnerSessionModel::class)->insert([
            'learner_id'   => $learnerId,
            'token_hash'   => hash('sha256', $raw),
            'device_label' => $deviceLabel,
            'expires_at'   => $expires,
        ]);

        return ['token' => $raw, 'expires_at' => (string) Format::iso($expires)];
    }

    /**
     * Resolves a bearer token to its child, or explains why not.
     *
     * @param string $raw Raw token from the Authorization header
     * @return array{learner: array<string, mixed>, session_id: int}
     * @throws ApiException 401 unknown/expired/revoked, 403 (code CONSENT_REQUIRED) consent not active
     */
    public function resolve(string $raw): array
    {
        if (! str_starts_with($raw, self::TOKEN_PREFIX) || strlen($raw) !== strlen(self::TOKEN_PREFIX) + 64) {
            throw new ApiException('Please ask a grown-up to sign you in again.', 401);
        }

        $session = model(PrimaryLearnerSessionModel::class)->where('token_hash', hash('sha256', $raw))->first();

        if ($session === null || $session['revoked_at'] !== null || $session['expires_at'] <= Format::now()) {
            throw new ApiException('Please ask a grown-up to sign you in again.', 401);
        }

        $learner = model(PrimaryLearnerModel::class)->find((int) $session['learner_id']);

        if ($learner === null) {
            throw new ApiException('Please ask a grown-up to sign you in again.', 401);
        }

        // The child's access hangs on the guardian's standing: if that adult account has been
        // banned, deactivated or is no longer a parent account, the child session stops too.
        if (! self::guardianInGoodStanding((int) $learner['guardian_id'])) {
            throw new ApiException('Please ask a grown-up to sign you in again.', 401);
        }

        if (! self::consentActive((int) $learner['id'])) {
            throw new ApiException('A grown-up needs to give permission again before you can carry on.', 403, [], ['code' => 'CONSENT_REQUIRED']);
        }

        return ['learner' => $learner, 'session_id' => (int) $session['id']];
    }

    /**
     * Revokes one session (child signs out on this device).
     *
     * @param int $sessionId Session id
     */
    public function revoke(int $sessionId): void
    {
        model(PrimaryLearnerSessionModel::class)->update($sessionId, ['revoked_at' => Format::now()]);
    }

    /**
     * Revokes every live session of a child (lost device, consent withdrawn).
     *
     * @param int $learnerId Child id
     * @return int Sessions revoked
     */
    public function revokeAll(int $learnerId): int
    {
        $model = model(PrimaryLearnerSessionModel::class);
        $live  = $model->where('learner_id', $learnerId)->where('revoked_at', null)->findColumn('id') ?? [];

        foreach ($live as $id) {
            $model->update((int) $id, ['revoked_at' => Format::now()]);
        }

        return count($live);
    }

    /**
     * Notes that a session was used. A plain query on purpose: this is housekeeping, not a
     * change to a child's record, and must not flood audit_log on every sync.
     *
     * @param int $sessionId Session id
     */
    public function touch(int $sessionId): void
    {
        Database::connect()->table('primary_learner_sessions')->where('id', $sessionId)->update(['last_used_at' => Format::now()]);
    }

    /**
     * Whether the managing adult's account is still an active, unbanned parent account.
     *
     * @param int $guardianId Shield user id
     */
    public static function guardianInGoodStanding(int $guardianId): bool
    {
        $user    = auth()->getProvider()->findById($guardianId);
        $profile = model(ProfileModel::class)->select('role')->where('user_id', $guardianId)->first();

        return $user !== null && (bool) $user->active && ! $user->isBanned() && ($profile['role'] ?? null) === 'parent';
    }

    /**
     * Whether the child has a live consent for the CURRENT notice version.
     *
     * @param int $learnerId Child id
     */
    public static function consentActive(int $learnerId): bool
    {
        return model(PrimaryConsentModel::class)
            ->where('learner_id', $learnerId)
            ->where('withdrawn_at', null)
            ->where('consent_version', config(Primary::class)->consentVersion)
            ->countAllResults() > 0;
    }
}
