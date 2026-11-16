<?php

declare(strict_types=1);

namespace App\Models\Primary;

use CodeIgniter\Model;

/**
 * Practice events (answers and lesson completions) synced from a child's device.
 *
 * Deliberately NOT an AuditableModel: copying every answer into the undeletable audit_log
 * would defeat the guardian's right to have a child's data deleted. The rows are themselves
 * append-only (the application never updates them) and are removed only when the guardian
 * deletes the profile, which is audited on primary_learners.
 */
class PrimaryAttemptModel extends Model
{
    protected $table         = 'primary_attempts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $protectFields = true;
    protected $allowedFields = [
        'learner_id', 'client_event_id', 'kind', 'lesson_id', 'lesson_version', 'item_id', 'skill',
        'phase', 'attempt_no', 'response', 'is_correct', 'hints_used', 'client_at',
    ];
    protected $validationRules = [
        'learner_id'      => 'required|is_natural_no_zero',
        'client_event_id' => 'required|exact_length[36]|regex_match[/^[0-9a-f-]{36}$/]',
        'kind'            => 'required|in_list[answer,lesson_complete]',
        'lesson_id'       => 'required|max_length[64]|regex_match[/^[a-z0-9-]+$/]',
        'lesson_version'  => 'required|is_natural_no_zero',
        'item_id'         => 'permit_empty|max_length[32]|alpha_dash',
        'skill'           => 'required|max_length[64]',
        'phase'           => 'permit_empty|in_list[guided,practice,extra]',
        'attempt_no'      => 'required|is_natural_no_zero|less_than_equal_to[20]',
        'response'        => 'permit_empty|max_length[500]',
        'is_correct'      => 'permit_empty|in_list[0,1]',
        'hints_used'      => 'permit_empty|is_natural|less_than_equal_to[5]',
        'client_at'       => 'required|valid_date[Y-m-d H:i:s]',
    ];
    protected $validationMessages = [];
}
