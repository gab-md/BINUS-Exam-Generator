<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'role', 'must_change_password', 'lecturer_code'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            // Assign a plain password; the "hashed" cast hashes it.
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    public function taughtCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_lecturer', 'user_id', 'course_id');
    }

    public function courses(): BelongsToMany
    {
        return $this->taughtCourses();
    }

    public function picAssignments(): HasMany
    {
        return $this->hasMany(CoursePicAssignment::class, 'lecturer_id');
    }

    public function isLecturer(): bool
    {
        return in_array($this->role, ['lecturer', 'lecturer_pic'], true);
    }

    public function isPic(): bool
    {
        return $this->role === 'lecturer_pic' || $this->picAssignments()->exists();
    }

    public function roleLabel(): string
    {
        if ($this->role === 'scc') {
            return 'SCC';
        }
        if ($this->role === 'deputy') {
            return 'Deputy';
        }
        if ($this->isPic()) {
            return 'Lecturer PIC';
        }
        return 'Lecturer';
    }
}
