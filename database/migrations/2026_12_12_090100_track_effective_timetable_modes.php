<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('timetable_slots', fn (Blueprint $table) => $table->string('schedule_mode', 12)->nullable());
        Schema::create('timetable_mode_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('effective_on');
            $table->string('mode', 12);
            $table->unique(['user_id', 'effective_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_mode_changes');
        Schema::table('timetable_slots', fn (Blueprint $table) => $table->dropColumn('schedule_mode'));
    }
};
