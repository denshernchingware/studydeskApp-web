<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_name');
            $table->string('storage_path')->unique();
            $table->string('kind', 4);
            $table->unsignedBigInteger('size_bytes');
            $table->longText('extracted_text')->nullable();
            $table->string('extraction_status', 12);
            $table->string('extraction_error')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'subject_id', 'extraction_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_resources');
    }
};
