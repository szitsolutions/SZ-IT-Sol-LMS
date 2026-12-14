<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_set_fee_record_and_add_partial_payment(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course = Course::create(['title' => 'Fee Course', 'slug' => 'fee-course', 'status' => 'active']);
        $batch = Batch::create([
            'course_id' => $course->id,
            'name' => 'Fee Batch',
            'slug' => 'fee-batch',
            'status' => 'active',
        ]);

        $feeResponse = $this->actingAs($admin)->postJson('/api/admin/manage/fees', [
            'student_id' => $student->id,
            'batch_id' => $batch->id,
            'assigned_amount' => 10000,
        ]);
        $feeResponse->assertCreated()->assertJsonPath('data.status', 'unpaid');
        $feeId = $feeResponse->json('data.id');

        $this->actingAs($admin)->postJson("/api/admin/manage/fees/{$feeId}/payments", [
            'amount' => 2500,
            'paid_at' => now()->toDateString(),
            'receipt_reference' => 'RCPT-001',
        ])->assertCreated();

        $this->assertDatabaseHas('fee_records', [
            'id' => $feeId,
            'paid_amount' => '2500.00',
            'status' => 'partial',
        ]);
    }

    public function test_approved_final_result_issues_a_publicly_verifiable_certificate(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course = Course::create(['title' => 'Certificate Course', 'slug' => 'certificate-course', 'status' => 'active']);
        $batch = Batch::create([
            'course_id' => $course->id,
            'trainer_id' => $trainer->id,
            'name' => 'Certificate Batch',
            'slug' => 'certificate-batch',
            'ends_at' => now()->subDay(),
            'status' => 'active',
        ]);
        Enrollment::create([
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'status' => 'active',
        ]);

        $result = $this->actingAs($trainer)->postJson('/api/trainer/final-results', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'outcome' => 'pass',
        ])->assertOk()->json('data.id');
        $identifier = $this->actingAs($admin)
            ->postJson("/api/admin/final-results/{$result}/approve", [])
            ->assertOk()
            ->json('data.certificate.identifier');

        $this->getJson('/api/certificates/verify?identifier='.$identifier)
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.identifier', $identifier);
    }
}
