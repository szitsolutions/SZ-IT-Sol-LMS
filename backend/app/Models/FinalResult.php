<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinalResult extends Model
{
    protected $fillable = [
        'batch_id', 'student_id', 'trainer_id', 'outcome', 'percentage', 'grade', 'remarks',
        'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'certificate_id',
    ];

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function trainer()
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function certificate()
    {
        return $this->belongsTo(Certificate::class);
    }
}
