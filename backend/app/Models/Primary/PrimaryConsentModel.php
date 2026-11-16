<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\AuditableModel;

/**
 * Guardian consent records per child (version, purposes, granted and withdrawn dates).
 */
class PrimaryConsentModel extends AuditableModel
{
    protected $table      = 'primary_consents';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'learner_id',
        'guardian_id',
        'consent_version',
        'purposes',
        'authority_confirmed',
        'granted_at',
        'withdrawn_at',
        'ip_address',
    ];
    protected $validationRules = [
        'learner_id' => 'required|is_natural_no_zero',
        'guardian_id' => 'required|is_natural_no_zero',
        'consent_version' => 'required|max_length[20]',
        'purposes' => 'required|valid_json',
        'authority_confirmed' => 'required|in_list[1]',
        'granted_at' => 'required|valid_date[Y-m-d H:i:s]',
        'withdrawn_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
        'ip_address' => 'permit_empty|max_length[45]',
    ];
    protected $validationMessages = [];
}
