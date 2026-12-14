<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalScopeTest extends TestCase
{
    use RefreshDatabase;

    private function setupBatchWithStudent(): array
    {
        $trainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);
        $student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $course = Course::create([
            'title' => 'Operations',
            'slug' => 'operations',
            'code' => 'OPS-101',
            'status' => 'active',
        ]);
        $batch = Batch::create([
            'course_id' => $course->id,
            'trainer_id' => $trainer->id,
            'name' => 'Operations Batch',
            'slug' => 'operations-batch',
            'status' => 'active',
        ]);
        Enrollment::create([
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        return compact('trainer', 'student', 'course', 'batch');
    }

    public function test_trainer_cannot_manage_resource_in_another_trainers_batch(): void
    {
        $setup = $this->setupBatchWithStudent();
        $otherTrainer = User::factory()->create(['role' => 'trainer', 'status' => 'active']);

        $this->actingAs($otherTrainer)->postJson('/api/trainer/resources', [
            'batch_id' => $setup['batch']->id,
            'title' => 'Forbidden Resource',
            'resource_type' => 'document',
            'drive_url' => 'https://drive.google.com/file/d/example',
            'visibility' => 'batch',
            'publication_status' => 'published',
        ])->assertForbidden();
    }

    public function test_trainer_can_create_assignment_and_student_can_submit_text(): void
    {
        $setup = $this->setupBatchWithStudent();

        $assignmentResponse = $this->actingAs($setup['trainer'])->postJson('/api/trainer/assignments', [
            'batch_id' => $setup['batch']->id,
            'title' => 'Design Task',
            'instructions' => 'Submit a short reflection.',
            'due_at' => now()->addDays(7)->toIso8601String(),
            'total_marks' => 20,
            'status' => 'published',
        ])->assertCreated();

        $assignment = Assignment::findOrFail($assignmentResponse->json('data.id'));

        $this->actingAs($setup['student'])->postJson("/api/student/assignments/{$assignment->id}/submit", [
            'submission_text' => 'My completed reflection.',
        ])->assertCreated();

        $this->actingAs($setup['student'])->postJson("/api/student/assignments/{$assignment->id}/submit", [
            'drive_url' => 'https://drive.google.com/file/d/example',
        ])->assertCreated();

        $this->assertDatabaseHas('submissions', [
            'assignment_id' => $assignment->id,
            'student_id' => $setup['student']->id,
            'status' => 'submitted',
            'drive_url' => 'https://drive.google.com/file/d/example',
        ]);
    }

    public function test_student_quiz_attempt_is_graded_and_result_can_be_released(): void
    {
        $setup = $this->setupBatchWithStudent();
        $quiz = Quiz::create([
            'batch_id' => $setup['batch']->id,
            'created_by' => $setup['trainer']->id,
            'title' => 'Operations Quiz',
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
            'duration_minutes' => 30,
            'attempt_limit' => 1,
            'release_results_at' => now()->subMinute(),
            'status' => 'published',
        ]);
        $question = QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_text' => 'Which status is positive?',
            'question_type' => 'single_choice',
            'marks' => 5,
            'sort_order' => 1,
        ]);
        $correct = QuizOption::create([
            'question_id' => $question->id,
            'option_text' => 'Present',
            'is_correct' => true,
        ]);

        $start = $this->actingAs($setup['student'])
            ->postJson("/api/student/quizzes/{$quiz->id}/start")
            ->assertCreated();
        $attemptId = $start->json('data.attempt_id');

        $this->actingAs($setup['student'])
            ->postJson("/api/student/quiz-attempts/{$attemptId}/submit", [
                'answers' => [['question_id' => $question->id, 'option_id' => $correct->id]],
            ])
            ->assertOk()
            ->assertJsonPath('data.score_visible', true)
            ->assertJsonPath('data.score', 5);
    }
}
