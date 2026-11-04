<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = ['name'];

    public function lecturers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_lecturer', 'course_id', 'user_id');
    }

    public function picAssignments(): HasMany
    {
        return $this->hasMany(CoursePicAssignment::class);
    }
}
