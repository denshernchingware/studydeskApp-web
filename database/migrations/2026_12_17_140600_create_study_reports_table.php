<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('published_at');
            $table->json('payload');
            $table->timestamps();

            $table->unique(['user_id', 'type', 'period_start']);
            $table->index(['user_id', 'published_at']);
        });

        Schema::table('telegram_accounts', function (Blueprint $table): void {
            $table->boolean('monthly_summary_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('telegram_accounts', function (Blueprint $table): void {
            $table->dropColumn('monthly_summary_enabled');
        });
        Schema::dropIfExists('study_reports');
    }
};
