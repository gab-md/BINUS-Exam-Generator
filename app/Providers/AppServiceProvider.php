<?php

namespace App\Providers;

use App\Models\CoursePicAssignment;
use App\Models\LecturerNotification;
use App\Support\AcademicPeriod;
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
        // When running "php artisan serve", touch a marker file and wipe session files
        // so that whenever the server restarts, all active sessions and remember-me tokens are reset
        // and users are forced to log in again.
        if ($this->app->runningInConsole()) {
            $argv = $_SERVER['argv'] ?? [];
            if (in_array('serve', $argv, true)) {
                $sessionPath = storage_path('framework/sessions');
                if (is_dir($sessionPath)) {
                    foreach (glob($sessionPath . '/*') as $file) {
                        if (is_file($file) && basename($file) !== '.gitignore') {
                            @unlink($file);
                        }
                    }
                }
                @file_put_contents(storage_path('framework/server_started_at'), (string) time());
            }
        }

        // Data every page needs: lecturer notifications and the SCC multi-PIC banner.
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $ready = $user && !$user->must_change_password;

            $notifications = collect();
            $multiPics = collect();

            $academicPeriods = AcademicPeriod::options();
            $currentPeriodValue = $academicPeriods[0];
            $selectedPeriod = AcademicPeriod::selected();

            if ($ready) {
                $notifications = LecturerNotification::where('user_id', $user->id)
                    ->whereNull('read_at')->latest()->get();
            }

            if ($ready && $user->role === 'scc') {
                // Lecturers who are PIC for 2 or more course classes in the selected period.
                $multiPics = CoursePicAssignment::with(['lecturer', 'course'])
                    ->where('academic_period', $selectedPeriod)
                    ->whereNotNull('lecturer_id')
                    ->orderBy('course_id')->orderBy('class_type')->get()
                    ->groupBy('lecturer_id')
                    ->filter(fn ($items) => $items->count() >= 2);
            }

            $view->with(compact('notifications', 'multiPics', 'academicPeriods', 'selectedPeriod', 'currentPeriodValue'));
        });
    }

    public static function selected(): string
    {
        $options = self::options();
        $period = request()->filled('academic_period')
            ? (string) request('academic_period')
            : session('academic_period');

        if (!in_array($period, $options, true)){
            $period = $options[0];
        }
        session(['academic_period' => $period]);

        return $period;
    }
}
