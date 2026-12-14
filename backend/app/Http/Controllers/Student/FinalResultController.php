<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\FinalResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinalResultController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $enrollments = Enrollment::query()
            ->where('student_id', $request->user()->id)
            ->whereIn('status', ['active', 'completed'])
            ->whereHas('batch', fn ($query) => $query->finished())
            ->with(['batch.course:id,title'])
            ->get();
        $results = FinalResult::where('student_id', $request->user()->id)
            ->whereIn('batch_id', $enrollments->pluck('batch_id'))
            ->with('certificate')
            ->get()
            ->keyBy('batch_id');

        return response()->json(['data' => $enrollments->map(function (Enrollment $enrollment) use ($results) {
            $result = $results->get($enrollment->batch_id);
            $certificate = $result?->certificate;

            return [
                'batch_id' => $enrollment->batch_id,
                'batch' => $enrollment->batch->name,
                'course' => $enrollment->batch->course?->title,
                'status' => $result?->status ?? 'not_submitted',
                'outcome' => $result?->outcome,
                'percentage' => $result?->percentage,
                'grade' => $result?->grade,
                'certificate' => $certificate?->status === 'issued' ? [
                    'identifier' => $certificate->identifier,
                    'issued_at' => $certificate->issued_at,
                ] : null,
            ];
        })]);
    }
}
