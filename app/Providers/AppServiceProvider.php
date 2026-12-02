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

            // Hitung periode tahun pelajaran berdasarkan server date time:
            // Bulan 3 - 8 : Genap (Tahun Ajaran: [Year-1]/[Year])
            // Bulan 9 - 2 : Ganjil (Jika bulan 9-12: [Year]/[Year+1], jika bulan 1-2: [Year-1]/[Year])
            $serverNow = now();
            $month = (int) $serverNow->format('n');
            $year = (int) $serverNow->format('Y');

            if ($month >= 3 && $month <= 8) {
                $curSem = 'Genap';
                $curAy = ($year - 1) . '/' . $year;
                $curBaseYear = $year - 1;
            } else {
                $curSem = 'Ganjil';
                $curAy = ($month >= 9) ? $year . '/' . ($year + 1) : ($year - 1) . '/' . $year;
                $curBaseYear = ($month >= 9) ? $year : ($year - 1);
            }
            $currentPeriodValue = "Semester {$curSem} {$curAy}";

            // Generate opsi periode (2 tahun ke belakang s/d 2 tahun ke depan)
            $academicPeriods = [];
            for ($offset = -2; $offset <= 2; $offset++) {
                $y = $curBaseYear + $offset;
                $ay = $y . '/' . ($y + 1);
                $academicPeriods[] = "Semester Ganjil {$ay}";
                $academicPeriods[] = "Semester Genap {$ay}";
            }

            // Simpan pilihan periode jika dikirim via query string / session
            $selectedPeriod = request('academic_period', session('academic_period', $currentPeriodValue));
            session(['academic_period' => $selectedPeriod]);

            if ($ready && $user->role === 'lecturer') {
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
}
