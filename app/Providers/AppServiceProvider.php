<?php

namespace App\Providers;

use App\Models\CoursePicAssignment;
use App\Models\LecturerNotification;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Data every page needs: lecturer notifications and the SCC multi-PIC banner.
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $ready = $user && !$user->must_change_password;

            $notifications = collect();
            $multiPics = collect();

            if ($ready && $user->role === 'lecturer') {
                $notifications = LecturerNotification::where('user_id', $user->id)
                    ->whereNull('read_at')->latest()->get();
            }

            if ($ready && $user->role === 'scc') {
                // Lecturers who are PIC for 2 or more course classes.
                $multiPics = CoursePicAssignment::with(['lecturer', 'course'])
                    ->orderBy('course_id')->orderBy('class_type')->get()
                    ->groupBy('lecturer_id')
                    ->filter(fn ($items) => $items->count() >= 2);
            }

            $view->with(compact('notifications', 'multiPics'));
        });
    }
}
