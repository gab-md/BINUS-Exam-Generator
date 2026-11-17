<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\CoursePicAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /** Every seeded account uses this password. */
    public const DEFAULT_PASSWORD = 'Exam@12345';

    public function run(): void
    {
        $accounts = [
            ['name' => 'SCC Admin', 'email' => 'scc@gmail.com', 'role' => 'scc'],
            ['name' => 'Deputy', 'email' => 'deputy@gmail.com', 'role' => 'deputy'],
            ['name' => 'Lecturer 1', 'email' => 'dosen1@gmail.com', 'role' => 'lecturer'],
            ['name' => 'Lecturer 2', 'email' => 'dosen2@gmail.com', 'role' => 'lecturer'],
            ['name' => 'Lecturer 3', 'email' => 'dosen3@gmail.com', 'role' => 'lecturer'],
        ];

        $users = [];
        foreach ($accounts as $account) {
            $users[$account['email']] = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'password' => self::DEFAULT_PASSWORD,
                    'must_change_password' => false,
                ]
            );
        }

        $courseMappings = [
            'Algorithm and Programming' => ['dosen1@gmail.com'],
            'Data Structures' => ['dosen1@gmail.com', 'dosen2@gmail.com'],
            'Algorithm Design and Analysis' => ['dosen2@gmail.com'],
            'Web Programming' => ['dosen1@gmail.com'],
        ];

        foreach ($courseMappings as $name => $emails) {
            $course = Course::firstOrCreate(['name' => $name]);
            $lecturerIds = array_map(fn ($e) => $users[$e]->id, $emails);
            $course->lecturers()->syncWithoutDetaching($lecturerIds);
        }
    }
}
