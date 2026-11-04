<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LecturerNotification extends Model
{
    protected $fillable = ['user_id', 'message', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
