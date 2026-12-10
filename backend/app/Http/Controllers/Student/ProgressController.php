<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\LearningResource;
use App\Models\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgressController extends Controller
{
    /** Published learning resources per enrolled batch, with the student's completion state. */
    public function resources(Request $request): JsonResponse
    {
        $studentId = $request->user()->id;
        $enrollments = Enrollment::where('student_id', $studentId)->where('status', 'active')
            ->with(['batch.course:id,title', 'batch.resources' => fn ($q) => $q->where('publication_status', 'published')
                ->select('id', 'batch_id', 'title', 'description', 'resource_type', 'drive_url')])->get();
        $done = DB::table('resource_completions')->where('student_id', $studentId)->pluck('learning_resource_id')->flip();

        $courses = $enrollments->map(function ($enrollment) use ($done) {
            $resources = $enrollment->batch->resources->map(fn ($r) => [...$r->toArray(), 'completed' => $done->has($r->id)])->values();
            $completed = $resources->where('completed', true)->count();

            return [
                'batch_id' => $enrollment->batch_id,
                'batch' => $enrollment->batch->name,
                'course' => $enrollment->batch->course->title ?? null,
                'resources' => $resources,
                'progress' => $resources->count() ? round($completed / $resources->count() * 100) : 0,
            ];
        })->values();

        return response()->json(['data' => $courses]);
    }

    public function complete(Request $request, LearningResource $learningResource): JsonResponse
    {
        $this->authorizeResource($request, $learningResource);
        DB::table('resource_completions')->updateOrInsert(
            ['learning_resource_id' => $learningResource->id, 'student_id' => $request->user()->id],
            ['completed_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        );

        return response()->json(['message' => 'Marked as completed.']);
    }

    public function uncomplete(Request $request, LearningResource $learningResource): JsonResponse
    {
        $this->authorizeResource($request, $learningResource);
        DB::table('resource_completions')->where('learning_resource_id', $learningResource->id)->where('student_id', $request->user()->id)->delete();

        return response()->json(['message' => 'Completion removed.']);
    }

    /** Graded assignments and released quiz scores for the signed-in student. */
    public function results(Request $request): JsonResponse
    {
        $studentId = $request->user()->id;
        $assignments = Submission::where('student_id', $studentId)->whereNotNull('marks')
            ->with('assignment:id,title,total_marks,batch_id')->latest('graded_at')->get()
            ->map(fn ($s) => ['type' => 'assignment', 'title' => $s->assignment->title, 'marks' => (float) $s->marks,
                'total' => (float) $s->assignment->total_marks, 'feedback' => $s->feedback, 'date' => $s->graded_at]);

        $quizzes = DB::table('quiz_attempts')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->where('quiz_attempts.student_id', $studentId)->whereNotNull('quiz_attempts.submitted_at')
            ->where(fn ($q) => $q->whereNull('quizzes.release_results_at')->orWhere('quizzes.release_results_at', '<=', now()))
            ->select('quizzes.id as quiz_id', 'quizzes.title', 'quiz_attempts.score', 'quiz_attempts.submitted_at')->get()
            ->map(fn ($a) => ['type' => 'quiz', 'title' => $a->title, 'marks' => (float) $a->score,
                'total' => (float) DB::table('quiz_questions')->where('quiz_id', $a->quiz_id)->sum('marks'), 'feedback' => null, 'date' => $a->submitted_at]);

        $items = $assignments->concat($quizzes)->map(fn ($i) => [...$i, 'percentage' => $i['total'] > 0 ? round($i['marks'] / $i['total'] * 100, 1) : 0])
            ->sortByDesc('date')->values();

        return response()->json(['data' => [
            'items' => $items,
            'average_percentage' => $items->isNotEmpty() ? round($items->avg('percentage'), 1) : null,
        ]]);
    }

    public function downloadSubmission(Request $request, Submission $submission): StreamedResponse
    {
        abort_unless($submission->student_id === $request->user()->id, 403);
        abort_unless($submission->file_path && Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path, $submission->file_name ?: 'submission');
    }

    private function authorizeResource(Request $request, LearningResource $resource): void
    {
        abort_unless($resource->publication_status === 'published', 404);
        abort_unless(Enrollment::where('student_id', $request->user()->id)->where('batch_id', $resource->batch_id)->where('status', 'active')->exists(), 403);
    }
}
