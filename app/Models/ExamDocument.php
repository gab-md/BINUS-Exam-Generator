<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamDocument extends Model
{
    public const TYPES = [
        'CO' => 'Course Outline (CO)',
        'DDPS' => 'DDPS',
        'EXAM_SCHEDULE' => 'Exam Schedule',
        'MEETING_LIST' => 'Lecturer Meeting List',
    ];

    protected $fillable = ['type', 'academic_period', 'course_id', 'title', 'file_path', 'original_name', 'uploaded_by'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
