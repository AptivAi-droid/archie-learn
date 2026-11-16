<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_class_members` table (Archie Learn Primary pilot). Links a child to a class. Created and revoked only by the guardian (or removed by the teacher).
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryClassMembersTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'class_id'    => $this->bigFkColumn(),
            'learner_id'  => $this->bigFkColumn(),
            'guardian_id' => $this->userIdColumn(),
            'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'active'],
            'revoked_at'  => ['type' => 'DATETIME', 'null' => true],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['class_id', 'learner_id']);
        $this->forge->addKey('learner_id');
        $this->forge->addForeignKey('class_id', 'primary_classes', 'id', 'CASCADE', 'CASCADE', 'fk_primary_members_class');
        $this->forge->addForeignKey('learner_id', 'primary_learners', 'id', 'CASCADE', 'CASCADE', 'fk_primary_members_learner');
        $this->forge->addForeignKey('guardian_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_primary_members_guardian');
        $this->createStandardTable('primary_class_members');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_class_members', true);
    }
}
