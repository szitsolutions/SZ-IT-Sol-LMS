<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\LearningResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LearningResourceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $resources = LearningResource::query()
            ->whereHas('batch', fn ($query) => $query->where('trainer_id', $request->user()->id))
            ->with('batch.course')
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $resources]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'resource_type' => ['required', Rule::in(['video', 'document', 'link', 'presentation', 'other'])],
            'drive_url' => ['required', 'url', 'max:2048'],
            'visibility' => ['required', Rule::in(['batch', 'course'])],
            'publication_status' => ['required', Rule::in(['draft', 'published', 'archived'])],
        ]);

        abort_unless(
            Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(),
            403,
        );

        $url = parse_url($data['drive_url']);
        if (! in_array($url['scheme'] ?? '', ['http', 'https'], true)) {
            abort(422, 'Only HTTP and HTTPS resource links are accepted.');
        }

        $resource = LearningResource::create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $resource->load('batch.course')], 201);
    }

    public function show(Request $request, LearningResource $learningResource): JsonResponse
    {
        abort_unless($learningResource->batch->trainer_id === $request->user()->id, 403);

        return response()->json(['data' => $learningResource->load('batch.course')]);
    }

    public function update(Request $request, LearningResource $learningResource): JsonResponse
    {
        abort_unless($learningResource->batch->trainer_id === $request->user()->id, 403);
        $data = $request->validate([
            'batch_id' => ['sometimes', 'integer', 'exists:batches,id'],
            'title' => ['sometimes', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'resource_type' => ['sometimes', Rule::in(['video', 'document', 'link', 'presentation', 'other'])],
            'drive_url' => ['sometimes', 'url', 'max:2048'],
            'visibility' => ['sometimes', Rule::in(['batch', 'course'])],
            'publication_status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
        ]);
        if (isset($data['batch_id'])) {
            abort_unless(Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(), 403);
        }
        $learningResource->update($data);

        return response()->json(['data' => $learningResource->fresh('batch.course')]);
    }

    public function destroy(Request $request, LearningResource $learningResource): JsonResponse
    {
        abort_unless($learningResource->batch->trainer_id === $request->user()->id, 403);
        $learningResource->update(['publication_status' => 'archived']);

        return response()->json(['message' => 'Learning resource archived.']);
    }
}
