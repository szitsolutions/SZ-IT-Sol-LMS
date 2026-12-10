<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $certificates = Certificate::with(['student', 'batch.course', 'issuer'])
            ->when($request->student_id, fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $certificates]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:users,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'issued_at' => ['nullable', 'date'],
        ]);

        $completed = Enrollment::where('student_id', $data['student_id'])
            ->where('batch_id', $data['batch_id'])
            ->whereIn('status', ['active', 'completed'])
            ->exists();
        abort_unless($completed, 422, 'The student must have an active or completed enrollment.');

        $minAttendance = (int) \App\Support\Settings::get('certificate_min_attendance');
        if ($minAttendance > 0) {
            $sessions = \Illuminate\Support\Facades\DB::table('attendance_sessions')->where('batch_id', $data['batch_id'])->count();
            $statuses = \App\Support\Settings::get('leave_counts_as_present') ? ['present', 'leave'] : ['present'];
            $attended = \Illuminate\Support\Facades\DB::table('attendance_records')
                ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
                ->where('attendance_sessions.batch_id', $data['batch_id'])->where('attendance_records.student_id', $data['student_id'])
                ->whereIn('attendance_records.status', $statuses)->count();
            $percentage = $sessions ? $attended / $sessions * 100 : 0;
            abort_if($percentage < $minAttendance, 422, "Attendance is {$percentage}%, below the required {$minAttendance}%.");
        }

        $existing = Certificate::where('student_id', $data['student_id'])->where('batch_id', $data['batch_id'])->first();
        $identifier = $existing?->identifier ?? 'SZLMS-'.now()->format('Y').'-'.strtoupper(bin2hex(random_bytes(5)));
        $certificate = Certificate::updateOrCreate(
            ['student_id' => $data['student_id'], 'batch_id' => $data['batch_id']],
            [
                'issued_by' => $request->user()->id,
                'identifier' => $identifier,
                'issued_at' => $data['issued_at'] ?? now()->toDateString(),
                'status' => 'issued',
                'public_verification_hash' => hash('sha256', $identifier),
            ],
        );

        \App\Support\Notifier::send([$certificate->student_id], 'certificate', 'Certificate issued', 'Your certificate is ready in the Certificates section.');

        return response()->json(['data' => $certificate->load(['student', 'batch.course', 'issuer'])], 201);
    }

    public function show(Request $request, Certificate $certificate): JsonResponse
    {
        return response()->json(['data' => $certificate->load(['student', 'batch.course', 'issuer'])]);
    }

    public function update(Request $request, Certificate $certificate): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:issued,revoked'],
            'issued_at' => ['nullable', 'date'],
        ]);
        $certificate->update($data);

        return response()->json(['data' => $certificate->fresh(['student', 'batch.course'])]);
    }

    public function destroy(Request $request, Certificate $certificate): JsonResponse
    {
        $certificate->update(['status' => 'revoked']);

        return response()->json(['message' => 'Certificate revoked.']);
    }

    public function verify(Request $request): JsonResponse
    {
        $identifier = $request->validate(['identifier' => ['required', 'string', 'max:80']])['identifier'];
        $certificate = Certificate::where('identifier', $identifier)
            ->where('status', 'issued')
            ->with(['student:id,name,identifier', 'batch.course:id,title'])
            ->first();
        if (! $certificate) {
            return response()->json(['data' => ['valid' => false]], 404);
        }

        return response()->json(['data' => [
            'valid' => true,
            'identifier' => $certificate->identifier,
            'issued_at' => $certificate->issued_at,
            'student_name' => $certificate->student->name,
            'course_title' => $certificate->batch->course->title ?? null,
        ]]);
    }
}
