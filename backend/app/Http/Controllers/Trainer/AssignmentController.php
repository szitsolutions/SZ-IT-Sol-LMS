<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Batch;
use App\Models\Submission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssignmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $assignments = Assignment::query()
            ->whereHas('batch', fn ($query) => $query->where('trainer_id', $request->user()->id))
            ->withCount('submissions')
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $assignments]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'max:10000'],
            'due_at' => ['required', 'date', 'after:now'],
            'total_marks' => ['required', 'integer', 'min:1', 'max:100000'],
            'reference_url' => ['nullable', 'url', 'max:2048'],
            'status' => ['required', Rule::in(['draft', 'published', 'closed', 'archived'])],
        ]);
        abort_unless(Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(), 403);

        $assignment = Assignment::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        if ($assignment->status === 'published') {
            \App\Support\Notifier::forBatchStudents($assignment->batch_id, 'assignment', 'New assignment', $assignment->title);
        }

        return response()->json(['data' => $assignment->load('batch')], 201);
    }

    public function show(Request $request, Assignment $assignment): JsonResponse
    {
        abort_unless($assignment->batch->trainer_id === $request->user()->id, 403);

        return response()->json(['data' => $assignment->load(['batch.course', 'submissions.student'])]);
    }

    public function update(Request $request, Assignment $assignment): JsonResponse
    {
        abort_unless($assignment->batch->trainer_id === $request->user()->id, 403);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:180'],
            'instructions' => ['sometimes', 'string', 'max:10000'],
            'due_at' => ['sometimes', 'date'],
            'total_marks' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'reference_url' => ['nullable', 'url', 'max:2048'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'closed', 'archived'])],
        ]);
        $assignment->update($data);

        return response()->json(['data' => $assignment->fresh('batch')]);
    }

    public function destroy(Request $request, Assignment $assignment): JsonResponse
    {
        abort_unless($assignment->batch->trainer_id === $request->user()->id, 403);
        $assignment->update(['status' => 'archived']);

        return response()->json(['message' => 'Assignment archived.']);
    }

    public function gradeSubmission(Request $request, Submission $submission): JsonResponse
    {
        abort_unless($submission->assignment->batch->trainer_id === $request->user()->id, 403);
        $data = $request->validate([
            'marks' => ['required', 'numeric', 'min:0', 'max:'.$submission->assignment->total_marks],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['graded', 'returned'])],
        ]);
        $submission->update([
            'marks' => $data['marks'],
            'feedback' => $data['feedback'] ?? null,
            'status' => $data['status'] ?? 'graded',
            'graded_at' => now(),
        ]);

        \App\Support\Notifier::send([$submission->student_id], 'grade', 'Assignment graded', "{$submission->assignment->title}: {$data['marks']}/{$submission->assignment->total_marks}");

        return response()->json(['data' => $submission->fresh(['assignment', 'student'])]);
    }
}
