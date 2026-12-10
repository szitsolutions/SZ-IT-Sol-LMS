<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    protected $fillable = [
        'title', 'slug', 'code', 'category_id', 'description', 'learning_outcomes', 'duration_hours', 'level', 'thumbnail', 'status',
    ];

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    public function category()
    {
        return $this->belongsTo(CourseCategory::class, 'category_id');
    }
}
