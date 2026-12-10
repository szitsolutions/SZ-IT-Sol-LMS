<?php

namespace Database\Seeders;

use App\Models\StudentProfile;
use App\Models\TrainerProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoAccountsSeeder extends Seeder
{
    private const PASSWORD = 'Lms-Demo-Only-2026!';

    public function run(): void
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            throw new RuntimeException('Demo accounts can only be seeded in local or testing environments.');
        }

        $accounts = [
            [
                'name' => 'Demo Administrator',
                'email' => 'admin.demo@szitsolutions.test',
                'identifier' => 'DEMO-ADM-001',
                'role' => 'admin',
            ],
            [
                'name' => 'Demo Trainer',
                'email' => 'trainer.demo@szitsolutions.test',
                'identifier' => 'DEMO-TRN-001',
                'role' => 'trainer',
            ],
            [
                'name' => 'Demo Student',
                'email' => 'student.demo@szitsolutions.test',
                'identifier' => 'DEMO-STU-001',
                'role' => 'student',
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'identifier' => $account['identifier'],
                    'password' => self::PASSWORD,
                    'role' => $account['role'],
                    'status' => 'active',
                    'email_verified_at' => now(),
                ],
            );

            if ($account['role'] === 'trainer') {
                TrainerProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    ['employee_number' => $account['identifier'], 'specialization' => 'LMS Demo'],
                );
            }

            if ($account['role'] === 'student') {
                StudentProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    ['student_identifier' => $account['identifier']],
                );
            }
        }
    }
}
