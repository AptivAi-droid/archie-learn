<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\AuditableModel;

/**
 * Child profiles (nickname only). The nickname and PIN material never enter audit_log, so a deleted profile leaves no identifying trace there.
 */
class PrimaryLearnerModel extends AuditableModel
{
    protected $table      = 'primary_learners';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'guardian_id',
        'display_name',
        'grade',
        'avatar',
        'language',
        'settings',
        'pin_salt',
        'pin_hash',
    ];
    protected $validationRules = [
        'guardian_id' => 'required|is_natural_no_zero',
        'display_name' => 'required|min_length[1]|max_length[30]',
        'grade' => 'required|is_natural_no_zero|less_than_equal_to[7]',
        'avatar' => 'required|alpha_dash|max_length[20]',
        'language' => 'required|alpha_dash|max_length[5]',
        'settings' => 'permit_empty|valid_json',
        'pin_salt' => 'permit_empty|exact_length[32]',
        'pin_hash' => 'permit_empty|exact_length[64]',
    ];
    protected $validationMessages = [];

    protected array $auditExclude = ['display_name', 'pin_salt', 'pin_hash'];
}
