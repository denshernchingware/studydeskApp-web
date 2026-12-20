<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table): void {
            $table->id();
            $table->string('question', 220);
            $table->text('answer');
            $table->timestamps();
        });

        $now = now();

        DB::table('faqs')->insert([
            [
                'question' => 'How is my attendance percentage calculated?',
                'answer' => 'StudyDesk divides the classes you marked Present by the scheduled classes that have already started in your tracked period. Future classes are not counted. Open Attendance to review the records for each subject.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'How do I add YouTube videos to my Study Queue?',
                'answer' => 'Create a regular YouTube playlist for your study videos, then open Planning → YouTube Study Queue to connect your Google account and select that playlist. Use Save in YouTube to add videos to it. The built-in Watch Later list is not supported.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'question' => 'Can I use Library documents in a quiz?',
                'answer' => 'Yes. Upload a text-based PDF or a DOCX under Study tools → Library. After the document is processed, open Quizzes and select Library documents as the question source. Scanned PDFs without selectable text cannot supply quiz questions.',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
