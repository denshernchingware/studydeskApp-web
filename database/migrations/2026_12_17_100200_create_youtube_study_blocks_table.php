<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('youtube_study_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('youtube_video_id')->constrained('youtube_videos')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('start_second');
            $table->unsignedInteger('end_second');
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'starts_at']);
            $table->index(['reminded_at', 'completed_at', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('youtube_study_blocks');
    }
};
