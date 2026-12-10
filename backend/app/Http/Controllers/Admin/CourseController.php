<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CourseRequest;
use App\Models\AuditLog;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class CourseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $courses = Course::query()
            ->with('category')
            ->when(request('search'), fn ($query, $search) => $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%")))
            ->when(request('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('title')
            ->paginate(min(min((int) request('per_page', 25), 100), 100));

        return response()->json(['data' => $courses]);
    }

    public function store(CourseRequest $request): JsonResponse
    {
        $course = Course::create([
            ...$request->validated(),
            'slug' => Str::slug($request->string('title').'-'.($request->string('code')->toString() ?: Str::random(5))),
        ]);
        $this->audit($request, 'course.created', $course);

        return response()->json(['data' => $course->load('category')], 201);
    }

    public function show(CourseRequest $request, Course $course): JsonResponse
    {
        return response()->json(['data' => $course->load(['category', 'batches.trainer', 'batches.enrollments'])]);
    }

    public function update(CourseRequest $request, Course $course): JsonResponse
    {
        $old = $course->toArray();
        $course->update([
            ...$request->validated(),
            'slug' => Str::slug($request->string('title').'-'.($request->string('code')->toString() ?: $course->id)),
        ]);
        $this->audit($request, 'course.updated', $course, $old);

        return response()->json(['data' => $course->load('category')]);
    }

    public function destroy(CourseRequest $request, Course $course): JsonResponse
    {
        $old = $course->toArray();
        $course->update(['status' => 'archived']);
        $this->audit($request, 'course.archived', $course, $old);

        return response()->json(['message' => 'Course archived. Historical records were preserved.']);
    }

    private function audit(CourseRequest $request, string $action, Course $course, ?array $old = null): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => Course::class,
            'entity_id' => $course->id,
            'old_values' => $old,
            'new_values' => $course->fresh()?->toArray(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
