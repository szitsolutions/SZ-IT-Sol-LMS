<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_is_restricted_from_other_role_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);

        $this->actingAs($admin)->getJson('/api/admin/dashboard')->assertOk();
        $this->actingAs($admin)->getJson('/api/trainer/dashboard')->assertForbidden();
        $this->actingAs($trainer)->getJson('/api/trainer/dashboard')->assertOk();
        $this->actingAs($trainer)->getJson('/api/student/dashboard')->assertForbidden();
        $this->actingAs($student)->getJson('/api/student/dashboard')->assertOk();
        $this->actingAs($student)->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_inactive_users_are_forbidden(): void
    {
        $inactive = User::factory()->create(['role' => 'admin', 'status' => 'inactive']);

        $this->actingAs($inactive)->getJson('/api/admin/dashboard')->assertForbidden();
    }

    public function test_trainer_dashboard_only_returns_the_trainers_assigned_batches(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $otherTrainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $course = Course::create(['title' => 'Assigned course', 'slug' => 'assigned-course', 'status' => 'active']);
        Batch::create([
            'course_id' => $course->id,
            'trainer_id' => $trainer->id,
            'name' => 'My batch',
            'slug' => 'my-batch',
            'status' => 'active',
        ]);
        Batch::create([
            'course_id' => $course->id,
            'trainer_id' => $otherTrainer->id,
            'name' => 'Other batch',
            'slug' => 'other-batch',
            'status' => 'active',
        ]);

        $this->actingAs($trainer)
            ->getJson('/api/trainer/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.batches')
            ->assertJsonFragment(['name' => 'My batch'])
            ->assertJsonMissing(['name' => 'Other batch']);
    }

    public function test_student_dashboard_only_returns_the_students_active_enrollments(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $otherStudent = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course = Course::create(['title' => 'Course', 'slug' => 'course', 'status' => 'active']);
        $batch = Batch::create([
            'course_id' => $course->id,
            'name' => 'Batch A',
            'slug' => 'batch-a',
            'status' => 'active',
        ]);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $otherStudent->id, 'status' => 'active']);

        $this->actingAs($student)
            ->getJson('/api/student/dashboard')
            ->assertOk()
            ->assertJsonCount(1, 'data.enrollments');
    }

    public function test_api_login_returns_user_json_and_logout_ends_the_session(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'password' => 'Valid-password-123',
            'status' => 'active',
        ]);

        $this->withHeader('Origin', 'http://localhost')
            ->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'Valid-password-123',
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'student');

        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->postJson('/api/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_sanctum_csrf_cookie_endpoint_is_available(): void
    {
        $this->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }
}
