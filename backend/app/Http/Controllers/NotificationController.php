<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = DB::table('notifications')
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->latest()
            ->paginate(min((int) $request->integer('per_page', 25), 100));

        return response()->json(['data' => $notifications]);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $updated = DB::table('notifications')
            ->where('id', $notification)
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->update(['read_at' => now(), 'updated_at' => now()]);
        abort_unless($updated, 404);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        DB::table('notifications')
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
