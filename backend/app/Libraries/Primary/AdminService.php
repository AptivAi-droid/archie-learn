<?php

declare(strict_types=1);

namespace App\Libraries\Primary;

use App\Libraries\Format;
use App\Models\Primary\PrimaryAccessLogModel;
use Config\Database;
use Config\Primary;

/**
 * Administrator view of the primary pilot. Least privilege: counts, content review status
 * and the access trail - never a child's nickname, answers or progress.
 */
class AdminService
{
    /**
     * @param ContentRepository $content Lesson files
     */
    public function __construct(private readonly ContentRepository $content = new ContentRepository())
    {
    }

    /**
     * Pilot overview. Viewing it is itself recorded.
     *
     * @param int $adminId Verified user id
     * @return array<string, mixed>
     */
    public function overview(int $adminId): array
    {
        AccessLog::record($adminId, 'admin', null, 'admin.overview');

        $db     = Database::connect();
        $config = config(Primary::class);
        $log    = model(PrimaryAccessLogModel::class)->orderBy('id', 'DESC')->findAll(100);

        return [
            'counts' => [
                'child_profiles'        => $db->table('primary_learners')->countAllResults(),
                'consents_active'       => $db->table('primary_consents')->where('withdrawn_at', null)->where('consent_version', $config->consentVersion)->countAllResults(),
                'consents_withdrawn'    => $db->table('primary_consents')->where('withdrawn_at IS NOT NULL')->countAllResults(),
                'classes'               => $db->table('primary_classes')->countAllResults(),
                'practice_events_30d'   => $db->table('primary_attempts')->where('created_at >', Format::now('-30 days'))->countAllResults(),
                'live_child_sessions'   => $db->table('primary_learner_sessions')->where('revoked_at', null)->where('expires_at >', Format::now())->countAllResults(),
            ],
            'settings' => [
                'consent_version'          => $config->consentVersion,
                'require_reviewed_content' => $config->requireReviewedContent,
                'ai_help'                  => 'off (no provider exists for primary learners)',
            ],
            'content'          => array_map(ContentRepository::meta(...), array_values($this->content->all())),
            'content_problems' => $this->content->problems(),
            'access_log'       => array_map(static fn (array $r): array => [
                'actor_id' => Format::intOrNull($r['actor_id']), 'role' => $r['actor_role'], 'learner_id' => Format::intOrNull($r['learner_id']),
                'action' => $r['action'], 'at' => Format::iso($r['created_at']),
            ], $log),
        ];
    }
}
