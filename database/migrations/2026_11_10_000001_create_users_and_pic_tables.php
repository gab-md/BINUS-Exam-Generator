<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default('lecturer'); // scc | deputy | lecturer | lecturer_pic
                $table->boolean('must_change_password')->default(true);
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('course_pic_assignments')) {
            Schema::create('course_pic_assignments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->string('class_type'); // global | regular
                $table->unsignedBigInteger('lecturer_id');
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->timestamps();
                $table->unique(['course_id', 'class_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_pic_assignments');
        Schema::dropIfExists('users');
    }
};
