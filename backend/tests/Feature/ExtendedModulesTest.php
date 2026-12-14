<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LearningResource;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtendedModulesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, array $extra = []): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', ...$extra]);
    }

    private function batchFor(User $trainer, ?User $student = null): Batch
    {
        $course = Course::create(['title' => 'Web', 'slug' => 'web-'.uniqid(), 'code' => 'W-'.uniqid(), 'status' => 'active']);
        $batch = Batch::create(['course_id' => $course->id, 'trainer_id' => $trainer->id, 'name' => 'B1', 'slug' => 'b1-'.uniqid(), 'status' => 'active']);
        if ($student) {
            Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        }

        return $batch;
    }

    public function test_admin_manages_trainers_and_others_cannot(): void
    {
        $admin = $this->user('admin');
        $payload = ['name' => 'Tara Trainer', 'email' => 'tara@example.test', 'identifier' => 'tr-01', 'password' => 'Str0ng-Passphrase-1', 'specialization' => 'Laravel'];

        $this->actingAs($admin)->postJson('/api/admin/manage/trainers', $payload)->assertCreated()->assertJsonPath('data.identifier', 'TR-01');
        $this->actingAs($admin)->postJson('/api/admin/manage/trainers', $payload)->assertUnprocessable();
        $trainer = User::where('email', 'tara@example.test')->firstOrFail();
        $this->actingAs($admin)->putJson("/api/admin/manage/trainers/{$trainer->id}", [...$payload, 'name' => 'Tara T.', 'status' => 'inactive'])->assertOk();
        $this->assertSame('inactive', $trainer->fresh()->status);

        $this->actingAs($this->user('trainer'))->getJson('/api/admin/manage/trainers')->assertForbidden();
        $this->actingAs($this->user('student'))->postJson('/api/admin/manage/trainers', $payload)->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'trainer.created']);
    }

    public function test_profile_update_and_password_change(): void
    {
        $student = $this->user('student', ['password' => 'Old-Passphrase-123']);
        $student->studentProfile()->create(['student_identifier' => 'S1']);
        $this->actingAs($student)->putJson('/api/profile', ['name' => 'New Name', 'phone' => '0300'])->assertOk()->assertJsonPath('data.name', 'New Name');
        $this->actingAs($student)->putJson('/api/profile/password', ['current_password' => 'wrong', 'password' => 'Brand-New-Passphrase-9', 'password_confirmation' => 'Brand-New-Passphrase-9'])->assertUnprocessable();
        $this->actingAs($student)->putJson('/api/profile/password', ['current_password' => 'Old-Passphrase-123', 'password' => 'Brand-New-Passphrase-9', 'password_confirmation' => 'Brand-New-Passphrase-9'])->assertOk();
        $this->assertTrue(\Hash::check('Brand-New-Passphrase-9', $student->fresh()->password));
    }

    public function test_trainer_quiz_lifecycle_and_multiple_choice_grading(): void
    {
        $trainer = $this->user('trainer');
        $student = $this->user('student');
        $batch = $this->batchFor($trainer, $student);
        $quizData = ['batch_id' => $batch->id, 'title' => 'Quiz 1', 'starts_at' => now()->subHour()->toDateTimeString(), 'attempt_limit' => 1, 'status' => 'published'];

        $this->actingAs($trainer)->postJson('/api/trainer/quizzes', $quizData)->assertUnprocessable(); // cannot publish empty quiz
        $quizId = $this->actingAs($trainer)->postJson('/api/trainer/quizzes', [...$quizData, 'status' => 'draft'])->assertCreated()->json('data.id');

        $this->actingAs($trainer)->postJson("/api/trainer/quizzes/{$quizId}/questions", [
            'question_text' => 'Pick one', 'question_type' => 'single_choice', 'marks' => 2,
            'options' => [['option_text' => 'a', 'is_correct' => true], ['option_text' => 'b', 'is_correct' => true]],
        ])->assertUnprocessable();
        $q1 = $this->actingAs($trainer)->postJson("/api/trainer/quizzes/{$quizId}/questions", [
            'question_text' => 'Pick all primes', 'question_type' => 'multiple_choice', 'marks' => 3,
            'options' => [['option_text' => '2', 'is_correct' => true], ['option_text' => '3', 'is_correct' => true], ['option_text' => '4', 'is_correct' => false]],
        ])->assertCreated()->json('data');
        $this->actingAs($trainer)->putJson("/api/trainer/quizzes/{$quizId}", ['status' => 'published'])->assertOk();

        $start = $this->actingAs($student)->postJson("/api/student/quizzes/{$quizId}/start")->assertCreated();
        $this->assertArrayNotHasKey('is_correct', $start->json('data.questions.0.options.0'));
        $correctIds = collect($q1['options'])->where('is_correct', true)->pluck('id')->all();
        $this->actingAs($student)->postJson('/api/student/quiz-attempts/'.$start->json('data.attempt_id').'/submit', [
            'answers' => [['question_id' => $q1['id'], 'option_ids' => $correctIds], ['question_id' => $q1['id'], 'option_ids' => [$correctIds[0]]]],
        ])->assertOk()->assertJsonPath('data.score', 3);

        $this->actingAs($trainer)->getJson("/api/trainer/quizzes/{$quizId}/results")->assertOk()->assertJsonPath('data.attempts.0.percentage', 100);
        $this->actingAs($trainer)->postJson("/api/trainer/quizzes/{$quizId}/questions", [
            'question_text' => 'late', 'question_type' => 'single_choice', 'marks' => 1,
            'options' => [['option_text' => 'a', 'is_correct' => true], ['option_text' => 'b', 'is_correct' => false]],
        ])->assertUnprocessable(); // locked after attempts

        $other = $this->user('trainer');
        $this->actingAs($other)->getJson("/api/trainer/quizzes/{$quizId}")->assertForbidden();
    }

    public function test_legacy_submission_files_are_not_downloadable(): void
    {
        $trainer = $this->user('trainer');
        $student = $this->user('student');
        $batch = $this->batchFor($trainer, $student);
        $assignment = Assignment::create(['batch_id' => $batch->id, 'created_by' => $trainer->id, 'title' => 'A', 'instructions' => 'x', 'due_at' => now()->addDay(), 'status' => 'published']);
        $submission = Submission::create([
            'assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'file_path' => 'submissions/legacy.pdf',
            'file_name' => 'legacy.pdf',
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->actingAs($student)->postJson("/api/student/assignments/{$assignment->id}/submit", [
            'drive_url' => 'https://drive.google.com/file/d/example',
        ])->assertCreated();
        $this->assertSame('submissions/legacy.pdf', $submission->fresh()->file_path);
        $this->actingAs($trainer)->getJson("/api/trainer/submissions/{$submission->id}/download")->assertNotFound();
        $this->actingAs($student)->getJson("/api/student/submissions/{$submission->id}/download")->assertNotFound();
    }

    public function test_assignment_submission_accepts_only_http_or_https_drive_links(): void
    {
        $trainer = $this->user('trainer');
        $student = $this->user('student');
        $batch = $this->batchFor($trainer, $student);
        $assignment = Assignment::create(['batch_id' => $batch->id, 'created_by' => $trainer->id, 'title' => 'A', 'instructions' => 'x', 'due_at' => now()->addDay(), 'status' => 'published']);

        $this->actingAs($student)->postJson("/api/student/assignments/{$assignment->id}/submit", [
            'drive_url' => 'javascript:alert(1)',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('drive_url');

        $this->actingAs($student)->postJson("/api/student/assignments/{$assignment->id}/submit", [
            'drive_url' => 'http://drive.google.com/file/d/example',
        ])->assertCreated();
    }

    public function test_resource_completion_progress_and_scope(): void
    {
        $trainer = $this->user('trainer');
        $student = $this->user('student');
        $batch = $this->batchFor($trainer, $student);
        $resource = LearningResource::create(['batch_id' => $batch->id, 'created_by' => $trainer->id, 'title' => 'Intro', 'resource_type' => 'document', 'drive_url' => 'https://drive.google.com/x', 'visibility' => 'batch', 'publication_status' => 'published']);

        $this->actingAs($student)->postJson("/api/student/resources/{$resource->id}/complete")->assertOk();
        $this->actingAs($student)->getJson('/api/student/resources')->assertOk()->assertJsonPath('data.0.progress', 100);
        $this->actingAs($this->user('student'))->postJson("/api/student/resources/{$resource->id}/complete")->assertForbidden();
        $this->actingAs($student)->deleteJson("/api/student/resources/{$resource->id}/complete")->assertOk();
        $this->actingAs($student)->getJson('/api/student/resources')->assertJsonPath('data.0.progress', 0);
    }

    public function test_reports_settings_exports_and_student_stats(): void
    {
        $admin = $this->user('admin');
        $trainer = $this->user('trainer');
        $student = $this->user('student', ['name' => '=cmd|calc']);
        $this->batchFor($trainer, $student);

        $this->actingAs($admin)->getJson('/api/admin/reports/overview')->assertOk()->assertJsonStructure(['data' => ['enrollments_by_course', 'attendance_by_batch', 'fees', 'completion_rate']]);
        $csv = $this->actingAs($admin)->get('/api/admin/reports/export/students')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->actingAs($admin)->get('/api/admin/reports/export/secrets')->assertNotFound();
        $this->actingAs($trainer)->getJson('/api/admin/reports/overview')->assertForbidden();

        $this->actingAs($admin)->putJson('/api/admin/settings', ['organization_name' => 'Acme', 'leave_counts_as_present' => false, 'certificate_min_attendance' => 75])->assertOk()->assertJsonPath('data.leave_counts_as_present', false);
        $this->actingAs($admin)->getJson('/api/admin/settings')->assertJsonPath('data.organization_name', 'Acme');
        $this->actingAs($student)->getJson('/api/student/dashboard')->assertOk()->assertJsonPath('data.stats.courses', 1);
        $this->actingAs($trainer)->getJson('/api/trainer/dashboard')->assertOk()->assertJsonPath('data.stats.students', 1);
        $this->actingAs($trainer)->getJson('/api/trainer/students')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_attendance_session_delete_is_owner_only(): void
    {
        $trainer = $this->user('trainer');
        $batch = $this->batchFor($trainer);
        $id = $this->actingAs($trainer)->postJson('/api/trainer/attendance', ['batch_id' => $batch->id, 'session_date' => '2026-12-01', 'title' => 'Day 1'])->assertCreated()->json('data.id');
        $this->actingAs($trainer)->postJson('/api/trainer/attendance', ['batch_id' => $batch->id, 'session_date' => '2026-12-01', 'title' => 'Day 1'])->assertUnprocessable();
        $this->actingAs($this->user('trainer'))->deleteJson("/api/trainer/attendance/{$id}")->assertForbidden();
        $this->actingAs($trainer)->deleteJson("/api/trainer/attendance/{$id}")->assertOk();
    }
}
