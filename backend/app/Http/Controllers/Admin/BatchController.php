<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BatchRequest;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BatchSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BatchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $batches = Batch::query()
            ->with(['course', 'trainer', 'schedules'])
            ->withCount(['enrollments' => fn ($query) => $query->where('status', 'active')])
            ->when(request('course_id'), fn ($query, $courseId) => $query->where('course_id', $courseId))
            ->when(request('trainer_id'), fn ($query, $trainerId) => $query->where('trainer_id', $trainerId))
            ->when(request('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('starts_at')
            ->paginate(min(min((int) request('per_page', 25), 100), 100));

        return response()->json(['data' => $batches]);
    }

    public function store(BatchRequest $request): JsonResponse
    {
        $batch = DB::transaction(function () use ($request) {
            $batch = Batch::create([
                ...$request->safe()->except(['schedules']),
                'slug' => Str::slug($request->string('name').'-'.$request->integer('course_id').'-'.Str::random(5)),
            ]);
            $this->syncSchedules($batch, $request->input('schedules', []));
            $this->audit($request, 'batch.created', $batch);

            return $batch->load(['course', 'trainer', 'schedules']);
        });

        return response()->json(['data' => $batch], 201);
    }

    public function show(BatchRequest $request, Batch $batch): JsonResponse
    {
        return response()->json([
            'data' => $batch->load([
                'course',
                'trainer',
                'schedules',
                'enrollments.student',
            ]),
        ]);
    }

    public function update(BatchRequest $request, Batch $batch): JsonResponse
    {
        $old = $batch->toArray();
        $batch = DB::transaction(function () use ($request, $batch) {
            $batch->update([
                ...$request->safe()->except(['schedules']),
                'slug' => Str::slug($request->string('name').'-'.$batch->course_id),
            ]);
            if ($request->has('schedules')) {
                $this->syncSchedules($batch, $request->input('schedules', []), true);
            }
            $this->audit($request, 'batch.updated', $batch, $old);

            return $batch->load(['course', 'trainer', 'schedules']);
        });

        return response()->json(['data' => $batch]);
    }

    public function destroy(BatchRequest $request, Batch $batch): JsonResponse
    {
        $old = $batch->toArray();
        $batch->update(['status' => 'archived']);
        $this->audit($request, 'batch.archived', $batch, $old);

        return response()->json(['message' => 'Batch archived. Historical enrollments were preserved.']);
    }

    private function syncSchedules(Batch $batch, array $schedules, bool $replace = false): void
    {
        if ($replace) {
            $batch->schedules()->delete();
        }

        foreach ($schedules as $schedule) {
            BatchSchedule::updateOrCreate(
                [
                    'batch_id' => $batch->id,
                    'day_of_week' => $schedule['day_of_week'],
                    'starts_at' => $schedule['starts_at'],
                ],
                ['ends_at' => $schedule['ends_at']],
            );
        }
    }

    private function audit(BatchRequest $request, string $action, Batch $batch, ?array $old = null): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => Batch::class,
            'entity_id' => $batch->id,
            'old_values' => $old,
            'new_values' => $batch->fresh()?->toArray(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
