<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('exam_questions', 'academic_period')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->string('academic_period')->nullable()->after('class_type');
                $table->index(['course_id', 'academic_period']);
                $table->index(['lecturer_id', 'academic_period']);
            });
        }

        if (!Schema::hasColumn('course_pic_assignments', 'academic_period')) {
            Schema::table('course_pic_assignments', function (Blueprint $table) {
                $table->string('academic_period')->nullable()->after('class_type');
                $table->index(['course_id', 'academic_period']);
                $table->index(['lecturer_id', 'academic_period']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('course_pic_assignments', 'academic_period')) {
            Schema::table('course_pic_assignments', function (Blueprint $table) {
                $table->dropIndex(['course_id', 'academic_period']);
                $table->dropIndex(['lecturer_id', 'academic_period']);
                $table->dropColumn('academic_period');
            });
        }

        if (Schema::hasColumn('exam_questions', 'academic_period')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->dropIndex(['course_id', 'academic_period']);
                $table->dropIndex(['lecturer_id', 'academic_period']);
                $table->dropColumn('academic_period');
            });
        }
    }
};
