<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamQuestion extends Model
{
    protected $fillable = [
        'title', 'course_id', 'class_type', 'academic_period', 'lecturer_id', 'content', 'custom_file_path', 'status',
        'deputy_notes', 'approved_at', 'finalized_at', 'formula_svgs', 'formula_pngs',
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
        if ($this->status === 'draft' && !empty($this->deputy_notes)) {
            return 'Revision requested';
        }

        return ucfirst(str_replace('_', ' ', $this->status));
    }

    public function sections(): array
    {
        return $this->content['sections'] ?? [];
    }

    public static function blankSubquestion(): array
    {
        return ['text' => '', 'points' => 0, 'lo' => []];
    }

    public static function blankQuestion(): array
    {
        return [
            'question' => '',
            'points' => 0,
            'lo' => [],
            'subquestions' => [],
        ];
    }

    public static function blankSection(): array
    {
        return [
            'title' => 'Essay',
            'percentage' => 100,
            'lo' => [],
            'questions' => [self::blankQuestion()],
        ];
    }
}
