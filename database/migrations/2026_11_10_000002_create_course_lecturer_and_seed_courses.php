<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // course_lecturer pivot for taughtCourses() relationship
        if (!Schema::hasTable('course_lecturer')) {
            Schema::create('course_lecturer', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['course_id', 'user_id']);
            });
        }

        // Populate courses table from course_list if courses is empty
        // Deduplicate by course_name since courses.name is unique
        if (DB::table('courses')->count() === 0 && Schema::hasTable('course_list')) {
            $names = DB::table('course_list')
                ->select('course_name')
                ->distinct()
                ->pluck('course_name');
            foreach ($names as $name) {
                DB::table('courses')->insert([
                    'name' => $name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_lecturer');
    }
};
