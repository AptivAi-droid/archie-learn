<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\AuditableModel;

/**
 * Membership of a child in a class, granted by the guardian.
 */
class PrimaryClassMemberModel extends AuditableModel
{
    protected $table      = 'primary_class_members';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'class_id',
        'learner_id',
        'guardian_id',
        'status',
        'revoked_at',
    ];
    protected $validationRules = [
        'class_id' => 'required|is_natural_no_zero',
        'learner_id' => 'required|is_natural_no_zero',
        'guardian_id' => 'required|is_natural_no_zero',
        'status' => 'required|in_list[active,revoked]',
        'revoked_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
    ];
    protected $validationMessages = [];
}
