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
        abort(403, 'Certificates are issued only after an approved final result.');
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
