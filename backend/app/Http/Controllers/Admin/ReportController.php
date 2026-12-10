<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function overview(): JsonResponse
    {
        $leaveCounts = (bool) Settings::get('leave_counts_as_present');
        $presentStatuses = $leaveCounts ? ['present', 'leave'] : ['present'];

        $enrollmentsByCourse = DB::table('enrollments')
            ->join('batches', 'batches.id', '=', 'enrollments.batch_id')
            ->join('courses', 'courses.id', '=', 'batches.course_id')
            ->groupBy('courses.id', 'courses.title')
            ->select('courses.title', DB::raw('count(*) as total'),
                DB::raw("sum(case when enrollments.status = 'completed' then 1 else 0 end) as completed"),
                DB::raw("sum(case when enrollments.status = 'active' then 1 else 0 end) as active"))
            ->orderByDesc('total')->limit(10)->get();

        $attendanceByBatch = DB::table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->join('batches', 'batches.id', '=', 'attendance_sessions.batch_id')
            ->groupBy('batches.id', 'batches.name')
            ->select('batches.name', DB::raw('count(*) as records'),
                DB::raw('sum(case when attendance_records.status in ('.implode(',', array_map(fn ($s) => "'{$s}'", $presentStatuses)).') then 1 else 0 end) as attended'))
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'records' => (int) $row->records,
                'percentage' => $row->records ? round($row->attended / $row->records * 100, 1) : 0]);

        $monthly = DB::table('enrollments')->select('enrolled_at', 'created_at')->get()
            ->groupBy(fn ($row) => substr((string) ($row->enrolled_at ?? $row->created_at), 0, 7))
            ->map->count()->sortKeys()->take(-12);

        $performance = DB::table('submissions')
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->whereNotNull('submissions.marks')
            ->selectRaw('avg(submissions.marks * 100.0 / assignments.total_marks) as avg_pct, count(*) as graded')
            ->first();

        $fees = DB::table('fee_records')->selectRaw('coalesce(sum(assigned_amount),0) as assigned, coalesce(sum(paid_amount),0) as paid')->first();
        $totalEnrollments = DB::table('enrollments')->count();
        $completed = DB::table('enrollments')->where('status', 'completed')->count();

        return response()->json(['data' => [
            'enrollments_by_course' => $enrollmentsByCourse,
            'attendance_by_batch' => $attendanceByBatch,
            'enrollments_by_month' => $monthly->map(fn ($count, $month) => ['month' => $month, 'total' => $count])->values(),
            'assignment_performance' => [
                'average_percentage' => $performance && $performance->avg_pct !== null ? round((float) $performance->avg_pct, 1) : null,
                'graded_submissions' => (int) ($performance->graded ?? 0),
            ],
            'completion_rate' => $totalEnrollments ? round($completed / $totalEnrollments * 100, 1) : 0,
            'fees' => ['assigned' => (float) $fees->assigned, 'paid' => (float) $fees->paid,
                'outstanding' => max(0, (float) $fees->assigned - (float) $fees->paid)],
        ]]);
    }

    public function export(string $type): StreamedResponse
    {
        abort_unless(in_array($type, ['students', 'enrollments', 'fees', 'attendance'], true), 404);

        [$headers, $rows] = match ($type) {
            'students' => [['ID', 'Name', 'Email', 'Student ID', 'Status', 'Created'],
                DB::table('users')->where('role', 'student')->orderBy('name')->select('id', 'name', 'email', 'identifier', 'status', 'created_at')->cursor()],
            'enrollments' => [['Student', 'Student ID', 'Course', 'Batch', 'Status', 'Enrolled'],
                DB::table('enrollments')->join('users', 'users.id', '=', 'enrollments.student_id')
                    ->join('batches', 'batches.id', '=', 'enrollments.batch_id')->join('courses', 'courses.id', '=', 'batches.course_id')
                    ->orderBy('users.name')->select('users.name', 'users.identifier', 'courses.title', 'batches.name as batch', 'enrollments.status', 'enrollments.enrolled_at')->cursor()],
            'fees' => [['Student', 'Batch', 'Assigned', 'Paid', 'Outstanding', 'Status'],
                DB::table('fee_records')->join('users', 'users.id', '=', 'fee_records.student_id')->join('batches', 'batches.id', '=', 'fee_records.batch_id')
                    ->orderBy('users.name')->selectRaw('users.name, batches.name as batch, fee_records.assigned_amount, fee_records.paid_amount, (fee_records.assigned_amount - fee_records.paid_amount) as outstanding, fee_records.status')->cursor()],
            'attendance' => [['Student', 'Batch', 'Session', 'Date', 'Status'],
                DB::table('attendance_records')->join('users', 'users.id', '=', 'attendance_records.student_id')
                    ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
                    ->join('batches', 'batches.id', '=', 'attendance_sessions.batch_id')
                    ->orderBy('attendance_sessions.session_date')->select('users.name', 'batches.name as batch', 'attendance_sessions.title', 'attendance_sessions.session_date', 'attendance_records.status')->cursor()],
        };

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                // Neutralise spreadsheet formula injection.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, array_values((array) $row)));
            }
            fclose($out);
        }, "{$type}-".now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
