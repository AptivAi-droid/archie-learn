<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\AuditableModel;

/**
 * Child device sessions. Stores a SHA-256 hash of the token, never the token.
 */
class PrimaryLearnerSessionModel extends AuditableModel
{
    protected $table      = 'primary_learner_sessions';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'learner_id',
        'token_hash',
        'device_label',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];
    protected $validationRules = [
        'learner_id' => 'required|is_natural_no_zero',
        'token_hash' => 'required|exact_length[64]',
        'device_label' => 'permit_empty|max_length[40]',
        'expires_at' => 'required|valid_date[Y-m-d H:i:s]',
        'revoked_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
        'last_used_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];
    protected $validationMessages = [];

    protected array $auditExclude = ['token_hash'];
}
