<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // Which lecturers teach which course (only these can be made PIC).
        Schema::create('course_lecturer', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['course_id', 'user_id']);
        });

        // One PIC per course per class type (global / regular).
        Schema::create('course_pic_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('class_type'); // global | regular
            $table->foreignId('lecturer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['course_id', 'class_type']);
        });

        Schema::create('exam_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // CO | DDPS | EXAM_SCHEDULE | MEETING_LIST
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete(); // CO only
            $table->string('title')->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('class_type'); // global | regular
            $table->foreignId('lecturer_id')->constrained('users')->cascadeOnDelete();
            $table->longText('content')->nullable(); // JSON: sections > sub-sections
            // draft | submitted | generated | revision_requested | approved | finalized
            $table->string('status')->default('draft');
            $table->text('deputy_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
        });

        Schema::create('copy_center_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_question_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status')->default('ready'); // ready | in_progress | completed
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('lecturer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lecturer_notifications');
        Schema::dropIfExists('copy_center_jobs');
        Schema::dropIfExists('exam_questions');
        Schema::dropIfExists('exam_documents');
        Schema::dropIfExists('course_pic_assignments');
        Schema::dropIfExists('course_lecturer');
        Schema::dropIfExists('courses');
    }
};
