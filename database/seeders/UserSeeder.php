<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /** Every seeded account uses this password and must change it on first login. */
    public const DEFAULT_PASSWORD = 'Exam@12345';

    public function run(): void
    {
        $accounts = [
            ['name' => 'SCC', 'email' => 'scc@gmail.com', 'role' => 'scc'],
            ['name' => 'Deputy', 'email' => 'deputy@gmail.com', 'role' => 'deputy'],
            ['name' => 'Lecturer 1', 'email' => 'dosen1@gmail.com', 'role' => 'lecturer'],
            ['name' => 'Lecturer 2', 'email' => 'dosen2@gmail.com', 'role' => 'lecturer'],
        ];

        $users = [];
        foreach ($accounts as $account) {
            $users[$account['email']] = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'password' => self::DEFAULT_PASSWORD,
                    'must_change_password' => true,
                ]
            );
        }

        // Sample courses and which lecturer teaches what. SCC can only choose a
        // PIC among the lecturers that teach the matching course.
        $courses = [
            'Algorithms and Programming' => ['dosen1@gmail.com', 'dosen2@gmail.com'],
            'Database Systems' => ['dosen1@gmail.com'],
            'Computer Networks' => ['dosen2@gmail.com'],
        ];

        foreach ($courses as $name => $emails) {
            $course = Course::firstOrCreate(['name' => $name]);
            $course->lecturers()->syncWithoutDetaching(array_map(fn ($e) => $users[$e]->id, $emails));
        }
    }
}
