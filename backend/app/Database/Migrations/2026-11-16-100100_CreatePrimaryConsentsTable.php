<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\ArchieMigration;

/**
 * Creates the `primary_consents` table (Archie Learn Primary pilot). Consent given or withdrawn by the guardian for one child: version, purposes and dates.
 *
 * Batch: 2026-11-16 primary pilot. Rollback: down() drops the table.
 * Section K: HYPOTHESIS - schema designed for the Grade 3 pilot; not yet reviewed against a
 * POPIA legal opinion.
 */
class CreatePrimaryConsentsTable extends ArchieMigration
{
    /**
     * Applies the migration.
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'learner_id'           => $this->bigFkColumn(),
            'guardian_id'          => $this->userIdColumn(),
            'consent_version'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'purposes'             => ['type' => 'JSON'],
            'authority_confirmed'  => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'granted_at'           => ['type' => 'DATETIME'],
            'withdrawn_at'         => ['type' => 'DATETIME', 'null' => true],
            'ip_address'           => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        ] + $this->timestampFields());
        $this->forge->addKey('id', true);
        $this->forge->addKey('learner_id');
        $this->forge->addForeignKey('learner_id', 'primary_learners', 'id', 'CASCADE', 'CASCADE', 'fk_primary_consents_learner');
        $this->forge->addForeignKey('guardian_id', 'users', 'id', 'CASCADE', 'CASCADE', 'fk_primary_consents_guardian');
        $this->createStandardTable('primary_consents');
    }

    /**
     * Reverts the migration.
     */
    public function down(): void
    {
        $this->forge->dropTable('primary_consents', true);
    }
}
