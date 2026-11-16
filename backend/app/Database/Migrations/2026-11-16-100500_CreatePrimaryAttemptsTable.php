<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_attempts` table (Archie Learn Primary pilot). Append-only practice events synced from a device. The server marks each answer itself.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryAttemptsTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'learner_id'      => $this->bigFkColumn(),
            'client_event_id' => ['type' => 'CHAR', 'constraint' => 36],
            'kind'            => ['type' => 'VARCHAR', 'constraint' => 16],
            'lesson_id'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'lesson_version'  => ['type' => 'INT', 'unsigned' => true],
            'item_id'         => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'skill'           => ['type' => 'VARCHAR', 'constraint' => 64],
            'phase'           => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'attempt_no'      => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 1],
            'response'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'is_correct'      => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'null' => true],
            'hints_used'      => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 0],
            'client_at'       => ['type' => 'DATETIME'],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['learner_id', 'client_event_id']);
        $this->forge->addKey(['learner_id', 'lesson_id']);
        $this->forge->addForeignKey('learner_id', 'primary_learners', 'id', 'CASCADE', 'CASCADE', 'fk_primary_attempts_learner');
        $this->createStandardTable('primary_attempts');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_attempts', true);
    }
}
