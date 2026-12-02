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
        Schema::table('exam_documents', function (Blueprint $table) {
            $table->string('academic_period')->nullable()->after('type');
            $table->index(['type', 'academic_period']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exam_documents', function (Blueprint $table) {
            $table->dropIndex(['type', 'academic_period']);
            $table->dropColumn('academic_period');
        });
    }
};
