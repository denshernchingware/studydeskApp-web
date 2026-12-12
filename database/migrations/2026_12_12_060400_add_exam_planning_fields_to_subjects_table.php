<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->date('exam_on')->nullable();
            $table->unsignedInteger('exam_remaining_minutes')->nullable();
            $table->string('exam_study_focus', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropColumn(['exam_on', 'exam_remaining_minutes', 'exam_study_focus']);
        });
    }
};
