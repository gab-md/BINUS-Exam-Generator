<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lecturer_list')) {
            Schema::create('lecturer_list', function (Blueprint $table) {
                $table->string('lecturer_code', 20)->primary();
                $table->string('lecturer_name', 200);
                $table->boolean('is_pic')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('users__lecturer')) {
            Schema::create('users__lecturer', function (Blueprint $table) {
                $table->id();
                $table->string('lecturer_code', 20)->nullable();
                $table->string('email', 150)->unique();
                $table->string('password');
                $table->boolean('must_change_password')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('users__lecturer');
        Schema::dropIfExists('lecturer_list');
    }
};
