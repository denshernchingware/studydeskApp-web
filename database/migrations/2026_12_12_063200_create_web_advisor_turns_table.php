<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_advisor_turns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_id');
            $table->text('question');
            $table->text('answer');
            $table->timestamps();

            $table->unique(['user_id', 'semester_id', 'request_id']);
            $table->index(['user_id', 'semester_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_advisor_turns');
    }
};
