<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_learners` table (Archie Learn Primary pilot). A child profile managed by a guardian. Holds a nickname only: no surname, birth date, photo, school or diagnosis.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryLearnersTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'guardian_id'   => $this->userIdColumn(),
            'display_name'  => ['type' => 'VARCHAR', 'constraint' => 30],
            'grade'         => ['type' => 'TINYINT', 'unsigned' => true],
            'avatar'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'sun'],
            'language'      => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => 'en'],
            'settings'      => ['type' => 'JSON', 'null' => true],
            'pin_salt'      => ['type' => 'CHAR', 'constraint' => 32, 'null' => true],
            'pin_hash'      => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addKey('guardian_id');
        $this->forge->addForeignKey('guardian_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_primary_learners_guardian');
        $this->createStandardTable('primary_learners');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_learners', true);
    }
}
