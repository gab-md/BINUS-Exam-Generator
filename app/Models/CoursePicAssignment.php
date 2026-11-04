<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoursePicAssignment extends Model
{
    public const CLASS_TYPES = ['global' => 'Global', 'regular' => 'Regular'];

    protected $fillable = ['course_id', 'class_type', 'lecturer_id', 'assigned_by'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    /** e.g. "Database Systems (Global)" */
    public function label(): string
    {
        return ($this->course?->name ?? 'Course') . ' (' . (self::CLASS_TYPES[$this->class_type] ?? $this->class_type) . ')';
    }
}
