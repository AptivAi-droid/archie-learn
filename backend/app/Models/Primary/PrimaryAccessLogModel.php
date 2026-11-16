<?php

declare(strict_types=1);

namespace App\Models\Primary;

use CodeIgniter\Model;
use LogicException;
use RuntimeException;

/**
 * Append-only record of adults (guardian, teacher, admin) viewing or changing a child's data.
 * Every mutating method throws, mirroring AuditLogModel. It stores ids and an action name only.
 */
class PrimaryAccessLogModel extends Model
{
    protected $table         = 'primary_access_log';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $protectFields = true;
    protected $allowedFields = ['actor_id', 'actor_role', 'learner_id', 'action', 'ip_address'];
    protected $validationRules = [
        'actor_id'   => 'permit_empty|is_natural_no_zero',
        'actor_role' => 'required|in_list[parent,teacher,admin,system]',
        'learner_id' => 'permit_empty|is_natural_no_zero',
        'action'     => 'required|max_length[40]|regex_match[/^[a-z_.]+$/]',
        'ip_address' => 'permit_empty|max_length[45]',
    ];
    protected $validationMessages = [];

    /**
     * Appends one access record.
     *
     * @param array<string, mixed> $row Values (see $allowedFields)
     * @throws RuntimeException If the insert fails
     */
    public function record(array $row): void
    {
        if ($this->insert($row) === false) {
            throw new RuntimeException('Access log insert failed: ' . implode(', ', $this->errors()));
        }
    }

    /**
     * Access records are immutable.
     *
     * @param mixed $id  Ignored
     * @param mixed $row Ignored
     * @throws LogicException Always
     */
    public function update($id = null, $row = null): bool
    {
        throw new LogicException('primary_access_log is append-only.');
    }

    /**
     * Access records can never be deleted.
     *
     * @param mixed $id    Ignored
     * @param bool  $purge Ignored
     * @throws LogicException Always
     */
    public function delete($id = null, bool $purge = false)
    {
        throw new LogicException('primary_access_log is append-only.');
    }

    /**
     * REPLACE would overwrite access records.
     *
     * @param array<string, mixed>|null $row       Ignored
     * @param bool                      $returnSQL Ignored
     * @throws LogicException Always
     */
    public function replace(?array $row = null, bool $returnSQL = false)
    {
        throw new LogicException('primary_access_log is append-only.');
    }
}
