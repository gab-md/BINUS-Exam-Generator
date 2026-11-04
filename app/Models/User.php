<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password', 'role', 'must_change_password'];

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

    public function picAssignments(): HasMany
    {
        return $this->hasMany(CoursePicAssignment::class, 'lecturer_id');
    }

    public function isLecturer(): bool
    {
        return $this->role === 'lecturer';
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            'scc' => 'SCC',
            'deputy' => 'Deputy',
            default => 'Lecturer',
        };
    }
}
