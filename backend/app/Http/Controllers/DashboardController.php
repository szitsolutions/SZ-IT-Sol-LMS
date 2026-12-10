<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function admin(): JsonResponse
    {
        $assigned = (float) DB::table('fee_records')->sum('assigned_amount');
        $paid = (float) DB::table('fee_records')->sum('paid_amount');

        return response()->json([
            'data' => [
                'students' => User::where('role', 'student')->count(),
                'trainers' => User::where('role', 'trainer')->count(),
                'courses' => Course::count(),
                'batches' => Batch::count(),
                'enrollments' => Enrollment::count(),
                'active_students' => User::where('role', 'student')->where('status', 'active')->count(),
                'active_trainers' => User::where('role', 'trainer')->where('status', 'active')->count(),
                'active_courses' => Course::where('status', 'active')->count(),
                'active_batches' => Batch::where('status', 'active')->count(),
                'pending_assignments' => DB::table('assignments')->whereIn('status', ['draft', 'published'])->count(),
                'attendance_sessions' => DB::table('attendance_sessions')->count(),
                'fee_summary' => [
                    'assigned' => $assigned,
                    'paid' => $paid,
                    'outstanding' => max(0, $assigned - $paid),
                ],
            ],
        ]);
    }

    public function trainer(Request $request): JsonResponse
    {
        $batches = Batch::query()
            ->where('trainer_id', $request->user()->id)
            ->with('course:id,title', 'sessions:id,batch_id,title,starts_at,status')
            ->withCount(['enrollments' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('starts_at')
            ->get(['id', 'course_id', 'name', 'starts_at', 'ends_at', 'status']);

        $batchIds = $batches->pluck('id');
        $stats = [
            'batches' => $batches->count(),
            'students' => DB::table('enrollments')->whereIn('batch_id', $batchIds)->where('status', 'active')->distinct('student_id')->count('student_id'),
            'pending_grading' => DB::table('submissions')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
                ->whereIn('assignments.batch_id', $batchIds)->where('submissions.status', 'submitted')->count(),
            'open_assignments' => DB::table('assignments')->whereIn('batch_id', $batchIds)->where('status', 'published')->where('due_at', '>=', now())->count(),
            'resources' => DB::table('learning_resources')->whereIn('batch_id', $batchIds)->where('publication_status', 'published')->count(),
            'quizzes' => DB::table('quizzes')->whereIn('batch_id', $batchIds)->where('status', 'published')->count(),
        ];

        return response()->json(['data' => ['batches' => $batches, 'stats' => $stats]]);
    }

    public function student(Request $request): JsonResponse
    {
        $enrollments = Enrollment::query()
            ->where('student_id', $request->user()->id)
            ->where('status', 'active')
            ->with([
                'batch.course:id,title,description',
                'batch.resources' => fn ($query) => $query->where('publication_status', 'published')
                    ->select('id', 'batch_id', 'title', 'description', 'resource_type', 'drive_url'),
            ])
            ->get(['id', 'batch_id', 'status', 'enrolled_at']);

        $studentId = $request->user()->id;
        $batchIds = $enrollments->pluck('batch_id');
        $submitted = DB::table('submissions')->where('student_id', $studentId)->pluck('assignment_id');
        $sessions = DB::table('attendance_sessions')->whereIn('batch_id', $batchIds)->count();
        $attended = DB::table('attendance_records')->where('student_id', $studentId)
            ->whereIn('status', \App\Support\Settings::get('leave_counts_as_present') ? ['present', 'leave'] : ['present'])->count();
        $grades = DB::table('submissions')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->where('submissions.student_id', $studentId)->whereNotNull('submissions.marks')
            ->get(['submissions.marks', 'assignments.total_marks']);
        $stats = [
            'courses' => $enrollments->count(),
            'pending_assignments' => DB::table('assignments')->whereIn('batch_id', $batchIds)->where('status', 'published')
                ->where('due_at', '>=', now())->whereNotIn('id', $submitted)->count(),
            'attendance_percentage' => $sessions ? round($attended / $sessions * 100, 1) : null,
            'average_grade' => $grades->isNotEmpty() ? round($grades->avg(fn ($g) => $g->marks / max(1, $g->total_marks) * 100), 1) : null,
            'open_quizzes' => DB::table('quizzes')->whereIn('batch_id', $batchIds)->where('status', 'published')->where('starts_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->count(),
            'unread_notifications' => DB::table('notifications')->where('notifiable_type', get_class($request->user()))
                ->where('notifiable_id', $studentId)->whereNull('read_at')->count(),
        ];

        return response()->json(['data' => ['enrollments' => $enrollments, 'stats' => $stats]]);
    }

    public function students(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->where('role', 'student')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'status', 'created_at']),
        ]);
    }

    public function trainers(): JsonResponse
    {
        return response()->json([
            'data' => User::query()->where('role', 'trainer')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'status', 'created_at']),
        ]);
    }

    public function courses(): JsonResponse
    {
        return response()->json([
            'data' => Course::query()->orderBy('title')
                ->get(['id', 'title', 'slug', 'status', 'duration_hours']),
        ]);
    }
}
