<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function defaultPeriod(): string
    {
        $serverNow = now();
        $month = (int) $serverNow->format('n');
        $year = (int) $serverNow->format('Y');

        if ($month >= 3 && $month <= 8) {
            $curSem = 'Genap';
            $curAy = ($year - 1) . '/' . $year;
        } else {
            $curSem = 'Ganjil';
            $curAy = ($month >= 9) ? $year . '/' . ($year + 1) : ($year - 1) . '/' . $year;
        }

        return "Semester {$curSem} {$curAy}";
    }

    public function up(): void
    {
        $period = $this->defaultPeriod();

        // Backfill any NULL academic_period rows to the current default period
        // so that switching to a different period shows completely separate data.
        DB::table('exam_documents')->whereNull('academic_period')->update(['academic_period' => $period]);
        DB::table('exam_questions')->whereNull('academic_period')->update(['academic_period' => $period]);
        DB::table('course_pic_assignments')->whereNull('academic_period')->update(['academic_period' => $period]);

        // Replace unique(course_id, class_type) with unique(course_id, class_type, academic_period).
        // Add the new unique index first so MySQL keeps an index on course_id for the foreign key.
        $indexes = collect(DB::select("SHOW INDEX FROM course_pic_assignments"))->pluck('Key_name')->unique();

        Schema::table('course_pic_assignments', function (Blueprint $table) use ($indexes) {
            if (!$indexes->contains('course_pic_period_unique')) {
                $table->unique(['course_id', 'class_type', 'academic_period'], 'course_pic_period_unique');
            }
            if ($indexes->contains('course_pic_assignments_course_id_class_type_unique')) {
                $table->dropUnique('course_pic_assignments_course_id_class_type_unique');
            }
        });
    }

    public function down(): void
    {
        $indexes = collect(DB::select("SHOW INDEX FROM course_pic_assignments"))->pluck('Key_name')->unique();

        Schema::table('course_pic_assignments', function (Blueprint $table) use ($indexes) {
            if (!$indexes->contains('course_pic_assignments_course_id_class_type_unique')) {
                $table->unique(['course_id', 'class_type'], 'course_pic_assignments_course_id_class_type_unique');
            }
            if ($indexes->contains('course_pic_period_unique')) {
                $table->dropUnique('course_pic_period_unique');
            }
        });
    }
};
