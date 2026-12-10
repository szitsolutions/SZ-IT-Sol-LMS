<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FeeRecord extends Model
{
    use HasFactory;

    protected $fillable = ['student_id', 'batch_id', 'assigned_amount', 'paid_amount', 'status', 'notes'];

    protected function casts(): array
    {
        return ['assigned_amount' => 'decimal:2', 'paid_amount' => 'decimal:2'];
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function recalculateStatus(): void
    {
        if ($this->status === 'waived') {
            return;
        }

        $assigned = (float) $this->assigned_amount;
        $paid = (float) $this->paid_amount;
        $this->status = $assigned <= 0 || $paid >= $assigned
            ? 'paid'
            : ($paid > 0 ? 'partial' : 'unpaid');
        $this->save();
    }
}
