<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoursePicAssignment extends Model
{
    public const CLASS_TYPES = [
        'regular'   => 'Regular',
        'global'    => 'Global',
        'variant_a' => 'Variant A',
        'variant_b' => 'Variant B',
        'variant_c' => 'Variant C',
        'variant_d' => 'Variant D',
        'shift_1'   => 'Shift 1',
        'shift_2'   => 'Shift 2',
    ];

    protected $fillable = ['course_id', 'class_type', 'academic_period', 'custom_label', 'lecturer_id', 'assigned_by'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    /** e.g. "Algorithm and Programming (Variant 1)" or "Algorithm and Programming (Variant 2)" */
    public function label(): string
    {
        $type = $this->class_type;

        if (isset(self::CLASS_TYPES[$type])) {
            $typeLabel = self::CLASS_TYPES[$type];
        } elseif (preg_match('/^variant_(\d+)$/i', $type, $m)) {
            $typeLabel = 'Variant ' . $m[1];
        } elseif (preg_match('/^var_(\d+)$/i', $type, $m)) {
            $typeLabel = 'Variant ' . $m[1];
        } else {
            $typeLabel = ucwords(str_replace('_', ' ', $type));
        }

        return ($this->course?->name ?? 'Course') . ' (' . $typeLabel . ')';
    }
}
