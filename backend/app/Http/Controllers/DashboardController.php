<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function admin(): JsonResponse
    {
        return response()->json([
            'data' => [
                'students' => User::where('role', 'student')->count(),
                'trainers' => User::where('role', 'trainer')->count(),
                'courses' => Course::count(),
                'batches' => Batch::count(),
                'enrollments' => Enrollment::count(),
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

        return response()->json(['data' => ['batches' => $batches]]);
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

        return response()->json(['data' => ['enrollments' => $enrollments]]);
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
