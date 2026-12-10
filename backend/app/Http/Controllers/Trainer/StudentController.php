<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Submission;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentController extends Controller
{
    /** Students in the trainer's own batches with progress metrics. */
    public function index(Request $request): JsonResponse
    {
        $batchIds = Batch::where('trainer_id', $request->user()->id)
            ->when($request->query('batch_id'), fn ($q, $id) => $q->whereKey($id))
            ->pluck('id');

        $enrollments = DB::table('enrollments')
            ->join('users', 'users.id', '=', 'enrollments.student_id')
            ->join('batches', 'batches.id', '=', 'enrollments.batch_id')
            ->whereIn('enrollments.batch_id', $batchIds)
            ->where('enrollments.status', 'active')
            ->when($request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('users.name', 'like', "%{$s}%")->orWhere('users.identifier', 'like', "%{$s}%")))
            ->orderBy('users.name')
            ->select('users.id as student_id', 'users.name', 'users.email', 'users.identifier', 'batches.id as batch_id', 'batches.name as batch')
            ->get();

        $presentStatuses = Settings::get('leave_counts_as_present') ? ['present', 'leave'] : ['present'];
        $attendance = DB::table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereIn('attendance_sessions.batch_id', $batchIds)
            ->get(['attendance_sessions.batch_id', 'attendance_records.student_id', 'attendance_records.status'])
            ->groupBy(fn ($r) => $r->batch_id.'-'.$r->student_id);
        $sessions = DB::table('attendance_sessions')->whereIn('batch_id', $batchIds)->selectRaw('batch_id, count(*) as c')->groupBy('batch_id')->pluck('c', 'batch_id');
        $grades = DB::table('submissions')
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->whereIn('assignments.batch_id', $batchIds)->whereNotNull('submissions.marks')
            ->get(['assignments.batch_id', 'submissions.student_id', 'submissions.marks', 'assignments.total_marks'])
            ->groupBy(fn ($r) => $r->batch_id.'-'.$r->student_id);

        $rows = $enrollments->map(function ($e) use ($attendance, $sessions, $grades, $presentStatuses) {
            $key = $e->batch_id.'-'.$e->student_id;
            $total = (int) ($sessions[$e->batch_id] ?? 0);
            $attended = collect($attendance[$key] ?? [])->whereIn('status', $presentStatuses)->count();
            $g = collect($grades[$key] ?? []);

            return [
                'student_id' => $e->student_id, 'name' => $e->name, 'email' => $e->email, 'identifier' => $e->identifier,
                'batch_id' => $e->batch_id, 'batch' => $e->batch,
                'attendance_percentage' => $total ? round($attended / $total * 100, 1) : null,
                'average_grade' => $g->isNotEmpty() ? round($g->avg(fn ($r) => $r->marks / max(1, $r->total_marks) * 100), 1) : null,
                'graded_submissions' => $g->count(),
            ];
        })->values();

        return response()->json(['data' => $rows]);
    }

    public function downloadSubmission(Request $request, Submission $submission): StreamedResponse
    {
        abort_unless($submission->assignment->batch->trainer_id === $request->user()->id, 403);
        abort_unless($submission->file_path && Storage::disk('local')->exists($submission->file_path), 404);

        return Storage::disk('local')->download($submission->file_path, $submission->file_name ?: 'submission');
    }
}
