<?php

namespace App\Models;

use Database\Factories\BatchSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BatchSession extends Model
{
    /** @use HasFactory<BatchSessionFactory> */
    use HasFactory;

    protected $fillable = ['batch_id', 'title', 'starts_at', 'ends_at', 'status'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }
}
