<?php

namespace App\Http\Controllers\Trainer;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $batchIds = Batch::where('trainer_id', $request->user()->id)->pluck('id');
        $announcements = Announcement::where('scope', 'batch')
            ->whereIn('batch_id', $batchIds)
            ->latest('published_at')
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $announcements]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'title' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        abort_unless(Batch::whereKey($data['batch_id'])->where('trainer_id', $request->user()->id)->exists(), 403);
        $announcement = Announcement::create([
            'created_by' => $request->user()->id,
            'scope' => 'batch',
            'batch_id' => $data['batch_id'],
            'title' => $data['title'],
            'body' => $data['body'],
            'published_at' => now(),
        ]);

        \App\Support\Notifier::forAnnouncement($announcement);

        return response()->json(['data' => $announcement], 201);
    }
}
