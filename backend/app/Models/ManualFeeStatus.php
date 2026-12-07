<?php

namespace App\Models;

use Database\Factories\ManualFeeStatusFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ManualFeeStatus extends Model
{
    /** @use HasFactory<ManualFeeStatusFactory> */
    use HasFactory;

    protected $fillable = ['student_id', 'batch_id', 'status', 'note', 'updated_by'];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }
}
