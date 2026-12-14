<?php

namespace App\Models;

use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    protected $fillable = [
        'course_id', 'trainer_id', 'name', 'slug', 'starts_at', 'ends_at', 'capacity', 'status',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function scopeFinished(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereIn('status', ['completed', 'archived'])
            ->orWhere('ends_at', '<=', now()));
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['completed', 'archived'], true)
            || ($this->ends_at !== null && $this->ends_at->isPast());
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function trainer()
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function sessions()
    {
        return $this->hasMany(BatchSession::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function resources()
    {
        return $this->hasMany(LearningResource::class);
    }

    public function schedules()
    {
        return $this->hasMany(BatchSchedule::class);
    }
}
