<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes in-app notifications into the framework `notifications` table. */
class Notifier
{
    public static function send(iterable $userIds, string $type, string $title, string $message, ?string $url = null): void
    {
        $now = now();
        $rows = [];
        foreach (collect($userIds)->unique()->values() as $id) {
            $rows[] = [
                'id' => (string) Str::uuid(), 'type' => $type, 'notifiable_type' => User::class, 'notifiable_id' => $id,
                'data' => json_encode(['title' => $title, 'message' => Str::limit($message, 240), 'url' => $url], JSON_UNESCAPED_UNICODE),
                'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('notifications')->insert($chunk);
        }
    }

    public static function forAnnouncement(Announcement $announcement): void
    {
        $batchIds = match ($announcement->scope) {
            'batch' => collect([$announcement->batch_id]),
            'course' => DB::table('batches')->where('course_id', $announcement->course_id)->pluck('id'),
            default => null,
        };

        if ($batchIds === null) {
            $users = User::whereIn('role', ['student', 'trainer'])->where('status', 'active')->pluck('id');
        } else {
            $students = DB::table('enrollments')->whereIn('batch_id', $batchIds)->where('status', 'active')->pluck('student_id');
            $trainers = DB::table('batches')->whereIn('id', $batchIds)->whereNotNull('trainer_id')->pluck('trainer_id');
            $users = $students->merge($trainers);
        }
        // The author already knows about their own announcement.
        self::send($users->reject(fn ($id) => $id === $announcement->created_by), 'announcement', $announcement->title, $announcement->body);
    }

    public static function forBatchStudents(int $batchId, string $type, string $title, string $message): void
    {
        self::send(DB::table('enrollments')->where('batch_id', $batchId)->where('status', 'active')->pluck('student_id'), $type, $title, $message);
    }
}
