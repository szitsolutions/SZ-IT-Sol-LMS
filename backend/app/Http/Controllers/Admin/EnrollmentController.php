<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EnrollmentRequest;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $enrollments = Enrollment::query()
            ->with(['student', 'batch.course'])
            ->when(request('batch_id'), fn ($query, $batchId) => $query->where('batch_id', $batchId))
            ->when(request('student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when(request('status'), fn ($query, $status) => $query->where('status', $status))
            ->latest()
            ->paginate(min(min((int) request('per_page', 25), 100), 100));

        return response()->json(['data' => $enrollments]);
    }

    public function store(EnrollmentRequest $request): JsonResponse
    {
        $existing = Enrollment::where('batch_id', $request->integer('batch_id'))
            ->where('student_id', $request->integer('student_id'))
            ->first();
        if ($existing) {
            throw ValidationException::withMessages(['student_id' => 'This student is already enrolled in the selected batch.']);
        }

        $enrollment = \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
        $batch = Batch::lockForUpdate()->findOrFail($request->integer('batch_id'));
        if ($batch->capacity) {
            $activeCount = Enrollment::where('batch_id', $batch->id)->where('status', 'active')->count();
            if ($activeCount >= $batch->capacity) {
                throw ValidationException::withMessages(['batch_id' => 'The batch has reached capacity.']);
            }
        }

        $enrollment = Enrollment::create([
            'batch_id' => $batch->id,
            'student_id' => $request->integer('student_id'),
            'status' => 'active',
            'enrolled_at' => now(),
        ]);
        $this->audit($request, 'enrollment.created', $enrollment);

        return $enrollment;
        });

        return response()->json(['data' => $enrollment->load(['student', 'batch.course'])], 201);
    }

    public function show(EnrollmentRequest $request, Enrollment $enrollment): JsonResponse
    {
        return response()->json(['data' => $enrollment->load(['student', 'batch.course', 'batch.trainer'])]);
    }

    public function update(EnrollmentRequest $request, Enrollment $enrollment): JsonResponse
    {
        $enrollment = DB::transaction(function () use ($request, $enrollment) {
            $enrollment = Enrollment::query()->lockForUpdate()->findOrFail($enrollment->id);
            $batchId = $request->integer('batch_id');
            $status = $request->input('status', $enrollment->status);
            $batchChanged = $batchId !== $enrollment->batch_id;
            $reactivated = $enrollment->status !== 'active' && $status === 'active';
            $old = $enrollment->toArray();

            if ($batchChanged || $reactivated) {
                $batch = Batch::query()->lockForUpdate()->findOrFail($batchId);

                if ($batchChanged && Enrollment::where('batch_id', $batch->id)
                    ->where('student_id', $enrollment->student_id)
                    ->whereKeyNot($enrollment->id)
                    ->exists()) {
                    throw ValidationException::withMessages(['batch_id' => 'This student is already enrolled in the target batch.']);
                }

                if ($status === 'active' && $batch->capacity !== null) {
                    $activeCount = Enrollment::where('batch_id', $batch->id)
                        ->where('status', 'active')
                        ->count();

                    if ($activeCount >= $batch->capacity) {
                        throw ValidationException::withMessages(['batch_id' => 'The batch has reached capacity.']);
                    }
                }
            }

            $enrollment->update([
                'batch_id' => $batchId,
                'status' => $status,
                'ended_at' => $status === 'active' ? null : ($status !== $enrollment->status ? now() : $enrollment->ended_at),
            ]);
            $this->audit($request, 'enrollment.updated', $enrollment, $old);

            return $enrollment;
        });

        return response()->json(['data' => $enrollment->load(['student', 'batch.course'])]);
    }

    public function destroy(EnrollmentRequest $request, Enrollment $enrollment): JsonResponse
    {
        $old = $enrollment->toArray();
        $enrollment->update(['status' => 'withdrawn', 'ended_at' => now()]);
        $this->audit($request, 'enrollment.withdrawn', $enrollment, $old);

        return response()->json(['message' => 'Enrollment withdrawn.']);
    }

    private function audit(EnrollmentRequest $request, string $action, Enrollment $enrollment, ?array $old = null): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => Enrollment::class,
            'entity_id' => $enrollment->id,
            'old_values' => $old,
            'new_values' => $enrollment->fresh()?->toArray(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
