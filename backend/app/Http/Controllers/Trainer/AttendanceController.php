<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $sessions = AttendanceSession::query()
            ->whereHas('batch', fn ($query) => $query->where('trainer_id', $request->user()->id))
            ->with(['batch.course', 'records.student'])
            ->latest('session_date')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $sessions]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'session_date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:180'],
        ]);

        abort_unless(Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(), 403);
        abort_if(AttendanceSession::where('batch_id', $data['batch_id'])->whereDate('session_date', $data['session_date'])
            ->where('title', $data['title'])->exists(), 422, 'A session with this title already exists for that date.');

        $session = AttendanceSession::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $session->load('batch.course')], 201);
    }

    public function show(Request $request, AttendanceSession $attendance): JsonResponse
    {
        abort_unless($attendance->batch->trainer_id === $request->user()->id, 403);

        return response()->json(['data' => $attendance->load(['batch.course', 'records.student'])]);
    }

    public function update(Request $request, AttendanceSession $attendance): JsonResponse
    {
        abort_unless($attendance->batch->trainer_id === $request->user()->id, 403);
        $data = $request->validate([
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'integer', 'exists:users,id'],
            'records.*.status' => ['required', Rule::in(['present', 'absent', 'leave'])],
            'records.*.remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        foreach ($data['records'] as $record) {
            $enrolled = $attendance->batch->enrollments()
                ->where('student_id', $record['student_id'])
                ->where('status', 'active')
                ->exists();
            abort_unless($enrolled, 422, 'Student is not actively enrolled in this batch.');

            AttendanceRecord::updateOrCreate(
                [
                    'attendance_session_id' => $attendance->id,
                    'student_id' => $record['student_id'],
                ],
                [
                    'status' => $record['status'],
                    'remarks' => $record['remarks'] ?? null,
                ],
            );
        }

        return response()->json(['data' => $attendance->load('records.student')]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, AttendanceSession $attendance): JsonResponse
    {
        abort_unless($attendance->batch->trainer_id === $request->user()->id, 403);
        $attendance->delete();

        return response()->json(['message' => 'Attendance session deleted.']);
    }
}
