<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_advisor_turns', function (Blueprint $table): void {
            $table->uuid('thread_key')->nullable();
            $table->index(['user_id', 'semester_id', 'thread_key', 'id'], 'web_advisor_thread_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('web_advisor_turns', function (Blueprint $table): void {
            $table->dropIndex('web_advisor_thread_lookup');
            $table->dropColumn('thread_key');
        });
    }
};
