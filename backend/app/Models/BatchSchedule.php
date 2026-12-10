<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BatchSchedule extends Model
{
    use HasFactory;

    protected $fillable = ['batch_id', 'day_of_week', 'starts_at', 'ends_at'];

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }
}
