<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\AccountService;
use App\Libraries\Primary\GuardianService;
use App\Libraries\Primary\TeacherService;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use Config\Primary;
use RuntimeException;

/**
 * Synthetic demo data for the primary pilot: one guardian, one teacher, one admin, two
 * invented children and one class. Every person here is made up.
 *
 * Refuses to run in production. The password comes from PRIMARY_DEMO_PASSWORD in `.env`;
 * if that is not set a random one is generated and printed once - nothing is hardcoded.
 *
 * Usage: php spark db:seed PrimaryDemoSeeder
 * Section K: VERIFIED synthetic - no real child or adult data.
 */
class PrimaryDemoSeeder extends Seeder
{
    /**
     * Seeds the demo accounts and profiles (skips if they already exist).
     */
    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('PrimaryDemoSeeder must never run in production.');
        }

        $accounts = new AccountService();

        if ($accounts->findUserByEmail('demo.parent@example.test') !== null) {
            CLI::write('Demo data already present - nothing changed.');

            return;
        }

        $password = (string) env('PRIMARY_DEMO_PASSWORD', '');
        $shown    = $password === '';
        $password = $shown ? bin2hex(random_bytes(6)) : $password;
        $ids      = [];

        foreach (['parent' => 'Thandeka', 'teacher' => 'Naledi', 'admin' => 'Admin'] as $role => $name) {
            $row        = $accounts->createAccount(['email' => "demo.{$role}@example.test", 'role' => $role, 'dob' => '1985-05-05', 'first_name' => $name], $password);
            $ids[$role] = (int) $row['user_id'];
        }

        $consent  = ['version' => config(Primary::class)->consentVersion, 'authority_confirmed' => true, 'accepted' => true];
        $guardian = new GuardianService();
        $class    = (new TeacherService())->create($ids['teacher'], ['name' => 'Grade 3 Demo', 'grade' => 3]);

        foreach ([['Lulu', 'sun'], ['Sam', 'kite']] as [$name, $avatar]) {
            $child = $guardian->create($ids['parent'], ['display_name' => $name, 'grade' => 3, 'avatar' => $avatar, 'consent' => $consent]);
            $guardian->joinClass($ids['parent'], $child['id'], ['code' => $class['join_code']]);
        }

        CLI::write('Demo accounts: demo.parent@example.test, demo.teacher@example.test, demo.admin@example.test');
        CLI::write($shown ? "Generated demo password (shown once): {$password}" : 'Password: the value of PRIMARY_DEMO_PASSWORD in .env');
    }
}
