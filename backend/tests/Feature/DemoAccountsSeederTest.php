<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class DemoAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_roles_idempotently_with_hashed_passwords(): void
    {
        $this->seed(DemoAccountsSeeder::class);
        $this->seed(DemoAccountsSeeder::class);

        foreach ([
            'admin.demo@szitsolutions.test' => 'admin',
            'trainer.demo@szitsolutions.test' => 'trainer',
            'student.demo@szitsolutions.test' => 'student',
        ] as $email => $role) {
            $user = User::where('email', $email)->firstOrFail();

            $this->assertSame($role, $user->role);
            $this->assertSame('active', $user->status);
            $this->assertTrue(Hash::check('Lms-Demo-Only-2026!', $user->password));
            $this->assertSame(1, User::where('email', $email)->count());
        }

        $this->assertDatabaseHas('trainer_profiles', ['employee_number' => 'DEMO-TRN-001']);
        $this->assertDatabaseHas('student_profiles', ['student_identifier' => 'DEMO-STU-001']);
    }

    public function test_it_refuses_to_seed_demo_accounts_outside_local_or_testing(): void
    {
        config(['app.env' => 'production']);

        $this->expectException(RuntimeException::class);

        app(DemoAccountsSeeder::class)->run();
    }
}
