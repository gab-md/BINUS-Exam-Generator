<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CopyCenterJob extends Model
{
    public const STATUSES = ['ready' => 'Ready', 'in_progress' => 'In progress', 'completed' => 'Completed'];

    protected $fillable = ['exam_question_id', 'status', 'notes'];

    public function examQuestion(): BelongsTo
    {
        return $this->belongsTo(ExamQuestion::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
