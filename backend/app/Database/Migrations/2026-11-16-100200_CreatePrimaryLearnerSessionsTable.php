<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_learner_sessions` table (Archie Learn Primary pilot). Device sessions for a child. Only a SHA-256 hash of the token is stored.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryLearnerSessionsTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'learner_id'   => $this->bigFkColumn(),
            'token_hash'   => ['type' => 'CHAR', 'constraint' => 64],
            'device_label' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'expires_at'   => ['type' => 'DATETIME'],
            'revoked_at'   => ['type' => 'DATETIME', 'null' => true],
            'last_used_at' => ['type' => 'DATETIME', 'null' => true],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey('learner_id');
        $this->forge->addForeignKey('learner_id', 'primary_learners', 'id', 'CASCADE', 'CASCADE', 'fk_primary_sessions_learner');
        $this->createStandardTable('primary_learner_sessions');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_learner_sessions', true);
    }
}
