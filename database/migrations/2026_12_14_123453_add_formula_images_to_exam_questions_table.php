<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_questions', function (Blueprint $table){
            $table->longText('formula_svgs')->nullable();
            $table->longText('formula_pngs')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('exam_questions', fn (Blueprint $t) => $t->dropColumn(['formula_svgs', 'formula_pngs']));
    }
};