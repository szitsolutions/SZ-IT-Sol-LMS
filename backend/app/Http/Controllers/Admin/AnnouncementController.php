<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $announcements = Announcement::query()
            ->with(['course:id,title', 'batch:id,name'])
            ->latest('published_at')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $announcements]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['global', 'course', 'batch'])],
            'course_id' => ['nullable', 'required_if:scope,course', 'exists:courses,id'],
            'batch_id' => ['nullable', 'required_if:scope,batch', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
            'published_at' => ['nullable', 'date'],
        ]);
        $announcement = Announcement::create([
            ...$data,
            'created_by' => $request->user()->id,
            'published_at' => $data['published_at'] ?? now(),
        ]);

        if ($announcement->published_at && $announcement->published_at->lessThanOrEqualTo(now())) {
            \App\Support\Notifier::forAnnouncement($announcement);
        }

        return response()->json(['data' => $announcement], 201);
    }

    public function show(Request $request, Announcement $announcement): JsonResponse
    {
        return response()->json(['data' => $announcement]);
    }

    public function update(Request $request, Announcement $announcement): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(['global', 'course', 'batch'])],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'title' => ['sometimes', 'string', 'max:180'],
            'body' => ['sometimes', 'string', 'max:10000'],
            'published_at' => ['nullable', 'date'],
        ]);
        $announcement->update($data);

        return response()->json(['data' => $announcement->fresh()]);
    }

    public function destroy(Request $request, Announcement $announcement): JsonResponse
    {
        $announcement->delete();

        return response()->json(['message' => 'Announcement deleted.']);
    }
}
