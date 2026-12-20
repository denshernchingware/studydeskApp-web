<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_tasks', function (Blueprint $table): void {
            $table->foreignId('catch_up_attendance_id')->nullable()->constrained('attendance_records')->cascadeOnDelete();
            $table->unsignedSmallInteger('catch_up_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('study_tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('catch_up_attendance_id');
            $table->dropColumn('catch_up_minutes');
        });
    }
};
