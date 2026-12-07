<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One current curriculum file per catalog year
        Schema::create('curriculum_files', function (Blueprint $table){
            $table->id();
            $table->unsignedSmallInteger('catalog_year')->unique();
            $table->string('file_path');
            $table->string('original_name');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_by_role', 20);
            $table->timestamps();
        });

        // Parsed courses, kept separately for each catalog year
        Schema::create('curriculum_courses', function (Blueprint $table){
            $table->id();
            $table->unsignedSmallInteger('catalog_year');
            $table->string('course_code', 20);
            $table->string('course_name');
            $table->timestamps();
            $table->unique(['catalog_year', 'course_code']);
            $table->index('course_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_courses');
        Schema::dropIfExists('curriculum_files');
    }
};
