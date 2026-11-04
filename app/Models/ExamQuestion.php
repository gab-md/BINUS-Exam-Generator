<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamQuestion extends Model
{
    protected $fillable = [
        'title', 'course_id', 'class_type', 'lecturer_id', 'content', 'status',
        'deputy_notes', 'approved_at', 'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'approved_at' => 'datetime',
            'finalized_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function copyCenterJob(): HasOne
    {
        return $this->hasOne(CopyCenterJob::class);
    }

    public function courseLabel(): string
    {
        return ($this->course?->name ?? 'Course') . ' (' . (CoursePicAssignment::CLASS_TYPES[$this->class_type] ?? $this->class_type) . ')';
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->status));
    }

    public function sections(): array
    {
        return $this->content['sections'] ?? [];
    }

    public static function blankSub(): array
    {
        return ['title' => '', 'lo' => '', 'question' => ''];
    }

    public static function blankSection(): array
    {
        return ['title' => '', 'lo' => '', 'subsections' => [self::blankSub()]];
    }
}
