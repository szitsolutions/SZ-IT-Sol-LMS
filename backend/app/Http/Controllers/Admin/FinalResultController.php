<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\FinalResult;
use App\Support\Notifier;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FinalResultController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'batch_id' => ['sometimes', 'integer', 'exists:batches,id'],
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $results = FinalResult::with(['student', 'trainer', 'batch.course', 'certificate'])
            ->when(isset($filters['batch_id']), fn ($query) => $query->where('batch_id', $filters['batch_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->latest('submitted_at')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json(['data' => $results]);
    }

    public function pendingCount(): JsonResponse
    {
        return response()->json(['data' => ['count' => FinalResult::where('status', 'pending')->count()]]);
    }

    public function approve(Request $request, FinalResult $finalResult): JsonResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);
        $result = DB::transaction(function () use ($request, $finalResult, $data) {
            $result = FinalResult::query()->lockForUpdate()->findOrFail($finalResult->id);
            if ($result->status === 'approved') {
                return $result->load(['student', 'batch.course', 'certificate']);
            }
            if ($result->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending results can be approved.']);
            }

            $enrollment = Enrollment::query()
                ->where('batch_id', $result->batch_id)
                ->where('student_id', $result->student_id)
                ->whereIn('status', ['active', 'completed'])
                ->lockForUpdate()
                ->first();
            if (! $enrollment) {
                throw ValidationException::withMessages(['student_id' => 'The student is no longer actively enrolled in this batch.']);
            }

            $this->assertAttendanceEligibility($result->batch_id, $result->student_id);
            $old = $result->toArray();
            $certificate = null;

            if ($result->outcome === 'pass') {
                $certificate = Certificate::query()
                    ->where('student_id', $result->student_id)
                    ->where('batch_id', $result->batch_id)
                    ->lockForUpdate()
                    ->first();
                if (! $certificate) {
                    $identifier = 'SZLMS-'.now()->format('Y').'-'.strtoupper(bin2hex(random_bytes(5)));
                    $certificate = Certificate::create([
                        'student_id' => $result->student_id,
                        'batch_id' => $result->batch_id,
                        'issued_by' => $request->user()->id,
                        'identifier' => $identifier,
                        'issued_at' => now()->toDateString(),
                        'status' => 'issued',
                        'public_verification_hash' => hash('sha256', $identifier),
                    ]);
                } else {
                    $certificate->update([
                        'issued_by' => $request->user()->id,
                        'issued_at' => now()->toDateString(),
                        'status' => 'issued',
                    ]);
                }
            }

            $enrollment->update(['status' => 'completed', 'ended_at' => $enrollment->ended_at ?? now()]);
            $result->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
                'certificate_id' => $certificate?->id,
            ]);
            $this->audit($request, 'final_result.approved', $result, $old);
            Notifier::send(
                [$result->student_id],
                'final_result',
                'Final result approved',
                $result->outcome === 'pass'
                    ? 'Your final result was approved and your certificate is available.'
                    : 'Your final result was approved. No certificate was issued.',
            );

            return $result->fresh(['student', 'batch.course', 'certificate']);
        });

        return response()->json(['data' => $result]);
    }

    public function reject(Request $request, FinalResult $finalResult): JsonResponse
    {
        $data = $request->validate([
            'review_note' => ['required', 'string', 'min:1', 'max:2000'],
        ]);
        $result = DB::transaction(function () use ($request, $finalResult, $data) {
            $result = FinalResult::query()->lockForUpdate()->findOrFail($finalResult->id);
            if ($result->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Only pending results can be rejected.']);
            }

            $old = $result->toArray();
            $result->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'],
            ]);
            $this->audit($request, 'final_result.rejected', $result, $old);
            Notifier::send(
                [$result->trainer_id],
                'final_result',
                'Final result needs revision',
                'An administrator rejected the result for '.$result->student->name.': '.$data['review_note'],
            );

            return $result->fresh(['student', 'trainer', 'batch.course']);
        });

        return response()->json(['data' => $result]);
    }

    private function assertAttendanceEligibility(int $batchId, int $studentId): void
    {
        $minimum = (int) Settings::get('certificate_min_attendance');
        if ($minimum <= 0) {
            return;
        }

        $sessions = DB::table('attendance_sessions')->where('batch_id', $batchId)->count();
        $statuses = Settings::get('leave_counts_as_present') ? ['present', 'leave'] : ['present'];
        $attended = DB::table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->where('attendance_sessions.batch_id', $batchId)
            ->where('attendance_records.student_id', $studentId)
            ->whereIn('attendance_records.status', $statuses)
            ->count();
        $percentage = $sessions ? $attended / $sessions * 100 : 0;

        if ($percentage < $minimum) {
            throw ValidationException::withMessages([
                'attendance' => "Attendance is {$percentage}%, below the required {$minimum}%.",
            ]);
        }
    }

    private function audit(Request $request, string $action, FinalResult $result, array $old): void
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
