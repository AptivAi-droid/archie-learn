<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_classes` table (Archie Learn Primary pilot). A teacher's primary class. Guardians add a child with the join code.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryClassesTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'teacher_id' => $this->userIdColumn(),
            'name'       => ['type' => 'VARCHAR', 'constraint' => 60],
            'grade'      => ['type' => 'TINYINT', 'unsigned' => true],
            'join_code'  => ['type' => 'CHAR', 'constraint' => 8],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('join_code');
        $this->forge->addKey('teacher_id');
        $this->forge->addForeignKey('teacher_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_primary_classes_teacher');
        $this->createStandardTable('primary_classes');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_classes', true);
    }
}
