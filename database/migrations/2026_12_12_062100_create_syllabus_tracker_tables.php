<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syllabus_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('name_key', 64);
            $table->timestamps();
            $table->unique(['subject_id', 'name_key']);
        });

        Schema::create('syllabus_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('syllabus_unit_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('name_key', 64);
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['syllabus_unit_id', 'name_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('syllabus_topics');
        Schema::dropIfExists('syllabus_units');
    }
};
