<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_access_log` table (Archie Learn Primary pilot). Append-only record of adults viewing or changing a child's data. No child names are stored here.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 * Production: GRANT SELECT, INSERT only on this table to the application user.
 */
class CreatePrimaryAccessLogTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'actor_id'   => $this->userIdColumn(true),
            'actor_role' => ['type' => 'VARCHAR', 'constraint' => 10],
            'learner_id' => $this->bigFkColumn(true),
            'action'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        // No foreign keys on purpose: these rows must outlive the accounts and profiles they describe.
        $this->forge->addKey('learner_id');
        $this->forge->addKey('actor_id');
        $this->forge->addKey('created_at');
        $this->createStandardTable('primary_access_log');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_access_log', true);
    }
}
