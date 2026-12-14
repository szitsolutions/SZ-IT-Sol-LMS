<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\FinalResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinalResultWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function batchFor(User $trainer, bool $finished = true): Batch
    {
        $course = Course::create([
            'title' => 'Final Result Course',
            'slug' => 'final-result-'.uniqid(),
            'status' => 'active',
        ]);

        return Batch::create([
            'course_id' => $course->id,
            'trainer_id' => $trainer->id,
            'name' => 'Final Result Batch',
            'slug' => 'final-result-batch',
            'ends_at' => $finished ? now()->subDay() : now()->addDay(),
            'status' => 'active',
        ]);
    }

    private function submit(User $trainer, Batch $batch, User $student, string $outcome = 'pass'): FinalResult
    {
        $response = $this->actingAs($trainer)->postJson('/api/trainer/final-results', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'outcome' => $outcome,
            'percentage' => 82.5,
            'grade' => 'A',
            'remarks' => 'Final review',
        ]);
        $response->assertOk();

        return FinalResult::where('batch_id', $batch->id)->where('student_id', $student->id)->firstOrFail();
    }

    public function test_trainer_cannot_submit_for_another_trainers_batch(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $owner = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($owner);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->actingAs($trainer)->postJson('/api/trainer/final-results', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'outcome' => 'pass',
        ])->assertForbidden();

        $this->assertDatabaseCount('final_results', 0);
    }

    public function test_trainer_cannot_submit_before_batch_end(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer, false);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);

        $this->actingAs($trainer)->postJson('/api/trainer/final-results', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'outcome' => 'pass',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('batch_id');

        $this->assertDatabaseCount('final_results', 0);
    }

    public function test_student_cannot_access_trainer_or_admin_result_endpoints(): void
    {
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $batch = $this->batchFor($trainer);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        $result = $this->submit($trainer, $batch, $student);

        $this->actingAs($student)->getJson('/api/trainer/final-results')->assertForbidden();
        $this->actingAs($student)->postJson('/api/trainer/final-results', [])->assertForbidden();
        $this->actingAs($student)->getJson('/api/admin/final-results')->assertForbidden();
        $this->actingAs($student)->postJson("/api/admin/final-results/{$result->id}/approve", [])->assertForbidden();
        $this->actingAs($student)->postJson("/api/admin/final-results/{$result->id}/reject", [])->assertForbidden();
        $this->actingAs($student)->getJson('/api/admin/final-results/pending-count')->assertForbidden();
    }

    public function test_trainer_can_submit_results_for_all_eligible_students_in_a_batch(): void
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $students = User::factory()->count(2)->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer);

        foreach ($students as $student) {
            Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        }

        $this->actingAs($trainer)->postJson('/api/trainer/final-results/submit-all', [
            'batch_id' => $batch->id,
            'results' => $students->map(fn (User $student) => [
                'student_id' => $student->id,
                'outcome' => 'pass',
                'percentage' => 80,
            ])->all(),
        ])->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertDatabaseCount('final_results', 2);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('final_results', ['batch_id' => $batch->id, 'status' => 'pending']);
    }

    public function test_approving_passing_result_issues_one_certificate_and_is_idempotent(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        $result = $this->submit($trainer, $batch, $student);

        $this->assertDatabaseHas('audit_logs', ['entity_id' => $result->id, 'action' => 'final_result.submitted']);

        $first = $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/approve", [])->assertOk();
        $identifier = $first->json('data.certificate.identifier');
        $certificateId = $first->json('data.certificate.id');
        $this->assertNotEmpty($identifier);
        $this->assertSame(1, Certificate::where('batch_id', $batch->id)->where('student_id', $student->id)->count());
        $this->assertDatabaseHas('enrollments', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $result->id, 'action' => 'final_result.approved']);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $student->id, 'type' => 'final_result']);

        $second = $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/approve", [])->assertOk();
        $this->assertSame($identifier, $second->json('data.certificate.identifier'));
        $this->assertSame($certificateId, $second->json('data.certificate.id'));
        $this->assertSame(1, Certificate::where('batch_id', $batch->id)->where('student_id', $student->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $student->id)->where('type', 'final_result')->count());
    }

    public function test_approving_failing_result_completes_enrollment_without_a_certificate(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer);
        $enrollment = Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        $result = $this->submit($trainer, $batch, $student, 'fail');

        $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/approve", [])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.certificate_id', null);

        $this->assertSame('completed', $enrollment->fresh()->status);
        $this->assertDatabaseCount('certificates', 0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $student->id, 'type' => 'final_result']);
    }

    public function test_rejection_requires_a_note_and_notifies_trainer_without_exposing_note_to_student(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        $result = $this->submit($trainer, $batch, $student);

        $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('review_note');
        $this->assertSame('pending', $result->fresh()->status);

        $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/reject", [
            'review_note' => 'Please verify the final score.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('audit_logs', ['entity_id' => $result->id, 'action' => 'final_result.rejected']);
        $notification = DB::table('notifications')->where('notifiable_id', $trainer->id)->where('type', 'final_result')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('Please verify the final score.', $notification->data);

        $this->actingAs($student)->getJson('/api/student/final-results')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'rejected')
            ->assertJsonMissing(['review_note' => 'Please verify the final score.']);

        $this->actingAs($trainer)->postJson('/api/trainer/final-results', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'outcome' => 'pass',
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.review_note', null);
    }

    public function test_approval_preserves_an_existing_certificate_identifier(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $batch = $this->batchFor($trainer);
        Enrollment::create(['batch_id' => $batch->id, 'student_id' => $student->id, 'status' => 'active']);
        $certificate = Certificate::create([
            'student_id' => $student->id,
            'batch_id' => $batch->id,
            'issued_by' => $admin->id,
            'identifier' => 'SZLMS-LEGACY-001',
            'issued_at' => now()->subYear()->toDateString(),
            'status' => 'revoked',
            'public_verification_hash' => hash('sha256', 'SZLMS-LEGACY-001'),
        ]);
        $result = $this->submit($trainer, $batch, $student);

        $this->actingAs($admin)->postJson("/api/admin/final-results/{$result->id}/approve", [])->assertOk()
            ->assertJsonPath('data.certificate.id', $certificate->id)
            ->assertJsonPath('data.certificate.identifier', 'SZLMS-LEGACY-001');

        $this->assertSame(1, Certificate::where('batch_id', $batch->id)->where('student_id', $student->id)->count());
        $this->assertSame('issued', $certificate->fresh()->status);
    }

    public function test_manual_certificate_issuance_endpoint_is_disabled(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)->postJson('/api/admin/manage/certificates', [])->assertForbidden();
        $this->assertDatabaseCount('certificates', 0);
    }
}
