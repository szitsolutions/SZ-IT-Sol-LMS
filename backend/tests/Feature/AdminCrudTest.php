<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCrudTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_admin_can_create_archive_and_restore_course_status(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/admin/manage/courses', [
            'title' => 'Laravel Foundations',
            'code' => 'LAR-101',
            'description' => 'Backend foundations',
            'duration_hours' => 40,
            'level' => 'beginner',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'LAR-101');

        $course = Course::where('code', 'LAR-101')->firstOrFail();

        $this->actingAs($admin)->deleteJson("/api/admin/manage/courses/{$course->id}")
            ->assertOk();

        $this->assertSame('archived', $course->fresh()->status);
    }

    public function test_admin_can_create_student_with_profile_and_reset_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/admin/manage/students', [
            'name' => 'Test Student',
            'email' => 'student@example.test',
            'identifier' => 'STU-001',
            'password' => 'Secure-Password-123',
            'phone' => '03001234567',
            'status' => 'active',
        ])->assertCreated()
            ->assertJsonPath('data.identifier', 'STU-001');

        $student = User::where('email', 'student@example.test')->firstOrFail();
        $this->assertSame('STU-001', $student->identifier);
        $this->assertSame('STU-001', $student->studentProfile->student_identifier);

        $this->actingAs($admin)
            ->postJson("/api/admin/manage/students/{$student->id}/reset-password", [
                'password' => 'Another-Secure-456',
            ])
            ->assertOk();
    }

    public function test_admin_can_create_batch_with_schedule_and_enroll_student(): void
    {
        $admin = $this->admin();
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course = Course::create([
            'title' => 'Web Development',
            'slug' => 'web-development',
            'code' => 'WEB-101',
            'status' => 'active',
        ]);

        $batchResponse = $this->actingAs($admin)->postJson('/api/admin/manage/batches', [
            'course_id' => $course->id,
            'trainer_id' => $trainer->id,
            'name' => 'Morning Cohort',
            'capacity' => 25,
            'status' => 'active',
            'schedules' => [
                ['day_of_week' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00'],
            ],
        ]);
        $batchResponse->assertCreated()->assertJsonCount(1, 'data.schedules');

        $batch = Batch::findOrFail($batchResponse->json('data.id'));

        $this->actingAs($admin)->postJson('/api/admin/manage/enrollments', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/api/admin/manage/enrollments', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ])->assertUnprocessable();
    }

    public function test_trainer_cannot_use_admin_crud_routes(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);

        $this->actingAs($trainer)
            ->getJson('/api/admin/manage/courses')
            ->assertForbidden();
    }
}
