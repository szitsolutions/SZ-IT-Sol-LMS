<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\FinalResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinalResultController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $batches = Batch::query()
            ->where('trainer_id', $request->user()->id)
            ->finished()
            ->when($request->integer('batch_id'), fn ($query, $id) => $query->whereKey($id))
            ->with([
                'course:id,title',
                'enrollments' => fn ($query) => $query->whereIn('status', ['active', 'completed'])
                    ->with('student:id,name,email,identifier'),
            ])
            ->orderBy('name')
            ->get();
        $results = FinalResult::whereIn('batch_id', $batches->modelKeys())
            ->get()
            ->keyBy(fn (FinalResult $result) => $result->batch_id.'-'.$result->student_id);

        return response()->json(['data' => $batches->map(fn (Batch $batch) => [
            'id' => $batch->id,
            'name' => $batch->name,
            'status' => $batch->status,
            'ends_at' => $batch->ends_at,
            'course' => $batch->course?->title,
            'students' => $batch->enrollments->map(function (Enrollment $enrollment) use ($batch, $results) {
                $result = $results->get($batch->id.'-'.$enrollment->student_id);

                return [
                    'student_id' => $enrollment->student_id,
                    'name' => $enrollment->student->name,
                    'identifier' => $enrollment->student->identifier,
                    'enrollment_status' => $enrollment->status,
                    'result' => $result,
                ];
            })->values(),
        ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateResult($request, true);
        $result = DB::transaction(function () use ($request, $data) {
            $batch = $this->ownedFinishedBatch($request, $data['batch_id']);
            $this->assertEligibleStudent($batch->id, $data['student_id']);

            return $this->saveResult($request, $batch->id, $data['student_id'], $data);
        });

        return response()->json(['data' => $result->load(['student', 'batch.course'])]);
    }

    public function update(Request $request, FinalResult $finalResult): JsonResponse
    {
        $data = $this->validateResult($request);
        $result = DB::transaction(function () use ($request, $finalResult, $data) {
            $batch = $this->ownedFinishedBatch($request, $finalResult->batch_id);
            abort_unless($finalResult->trainer_id === $request->user()->id, 403);
            $this->assertEligibleStudent($batch->id, $finalResult->student_id);

            return $this->saveResult($request, $batch->id, $finalResult->student_id, $data);
        });

        return response()->json(['data' => $result->load(['student', 'batch.course'])]);
    }

    public function submitAll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'results' => ['required', 'array', 'min:1'],
            'results.*.student_id' => ['required', 'integer', 'distinct'],
            'results.*.outcome' => ['required', 'in:pass,fail'],
            'results.*.percentage' => ['nullable', 'numeric', 'between:0,100'],
            'results.*.grade' => ['nullable', 'string', 'max:50'],
            'results.*.remarks' => ['nullable', 'string', 'max:5000'],
        ]);
        $results = DB::transaction(function () use ($request, $data) {
            $batch = $this->ownedFinishedBatch($request, $data['batch_id']);
            $studentIds = collect($data['results'])->pluck('student_id');
            $eligibleIds = Enrollment::where('batch_id', $batch->id)
                ->whereIn('student_id', $studentIds)
                ->whereIn('status', ['active', 'completed'])
                ->pluck('student_id');

            if ($eligibleIds->count() !== $studentIds->count()) {
                throw ValidationException::withMessages(['results' => 'Every student must have an active or completed enrollment in this batch.']);
            }

            return collect($data['results'])->map(fn ($result) => $this->saveResult(
                $request,
                $batch->id,
                $result['student_id'],
                $result,
            ));
        });

        return response()->json([
            'data' => $results->map(fn (FinalResult $result) => $result->load(['student', 'batch.course']))->values(),
        ]);
    }

    private function validateResult(Request $request, bool $includeIds = false): array
    {
        $rules = [
            'outcome' => ['required', 'in:pass,fail'],
            'percentage' => ['nullable', 'numeric', 'between:0,100'],
            'grade' => ['nullable', 'string', 'max:50'],
            'remarks' => ['nullable', 'string', 'max:5000'],
        ];
        if ($includeIds) {
            $rules = ['batch_id' => ['required', 'integer', 'exists:batches,id'], 'student_id' => ['required', 'integer', 'exists:users,id']] + $rules;
        }

        return $request->validate($rules);
    }

    private function ownedFinishedBatch(Request $request, int $batchId): Batch
    {
        $batch = Batch::query()
            ->whereKey($batchId)
            ->where('trainer_id', $request->user()->id)
            ->lockForUpdate()
            ->first();
        abort_unless($batch, 403);

        if (! $batch->isFinished()) {
            throw ValidationException::withMessages(['batch_id' => 'Final results can only be submitted after the batch is finished.']);
        }

        return $batch;
    }

    private function assertEligibleStudent(int $batchId, int $studentId): void
    {
        if (! Enrollment::where('batch_id', $batchId)
            ->where('student_id', $studentId)
            ->whereIn('status', ['active', 'completed'])
            ->exists()) {
            throw ValidationException::withMessages(['student_id' => 'The student must have an active or completed enrollment in this batch.']);
        }
    }

    private function saveResult(Request $request, int $batchId, int $studentId, array $data): FinalResult
    {
        $result = FinalResult::query()
            ->where('batch_id', $batchId)
            ->where('student_id', $studentId)
            ->lockForUpdate()
            ->first();

        if ($result && ! in_array($result->status, ['pending', 'rejected'], true)) {
            throw ValidationException::withMessages(['student_id' => 'An approved result cannot be changed.']);
        }

        $old = $result?->toArray();
        $attributes = [
            'trainer_id' => $request->user()->id,
            'outcome' => $data['outcome'],
            'percentage' => $data['percentage'] ?? null,
            'grade' => $data['grade'] ?? null,
            'remarks' => $data['remarks'] ?? null,
            'status' => 'pending',
            'submitted_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ];

        if ($result) {
            $result->update($attributes);
        } else {
            $result = FinalResult::create([
                'batch_id' => $batchId,
                'student_id' => $studentId,
                ...$attributes,
            ]);
        }

        $this->audit($request, 'final_result.submitted', $result, $old);

        return $result;
    }

    private function audit(Request $request, string $action, FinalResult $result, ?array $old = null): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => FinalResult::class,
            'entity_id' => $result->id,
            'old_values' => $old,
            'new_values' => $result->fresh()?->toArray(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
