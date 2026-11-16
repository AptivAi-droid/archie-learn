<?php

declare(strict_types=1);

namespace App\Models\Primary;

use App\Models\AuditableModel;

/**
 * Primary classes owned by a teacher.
 */
class PrimaryClassModel extends AuditableModel
{
    protected $table      = 'primary_classes';
    protected $primaryKey = 'id';
    protected $allowedFields = [
        'teacher_id',
        'name',
        'grade',
        'join_code',
    ];
    protected $validationRules = [
        'teacher_id' => 'required|is_natural_no_zero',
        'name' => 'required|min_length[1]|max_length[60]',
        'grade' => 'required|is_natural_no_zero|less_than_equal_to[7]',
        'join_code' => 'required|exact_length[8]|alpha_numeric',
    ];
    protected $validationMessages = [];

    protected array $auditExclude = ['join_code'];
}
