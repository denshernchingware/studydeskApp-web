<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_security_events', fn (Blueprint $table) => $table->text('excerpt')->nullable());
    }

    public function down(): void
    {
        Schema::table('ai_security_events', fn (Blueprint $table) => $table->dropColumn('excerpt'));
    }
};
