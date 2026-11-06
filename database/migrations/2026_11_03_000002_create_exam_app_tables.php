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

        // Removed for now: course_lecturer, course_pic_assignments, users.
        // Columns that used to point at users are plain integers (no foreign key)
        // because accounts live in users__deputy / users__scc / users__lecturer.

        Schema::create('exam_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type'); // CO | DDPS | EXAM_SCHEDULE | MEETING_LIST
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete(); // CO only
            $table->string('title')->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->unsignedInteger('uploaded_by'); // deputy/SCC account id
            $table->timestamps();
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('class_type'); // global | regular
            $table->unsignedInteger('lecturer_id'); // users__lecturer.id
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
            $table->unsignedInteger('user_id'); // users__lecturer.id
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
        Schema::dropIfExists('courses');
    }
};
