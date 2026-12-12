<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'subject_id', 'level', 'questions'])]
class QuizAttempt extends Model
{
    protected $hidden = ['questions', 'answers'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected function casts(): array
    {
        return ['questions' => 'array', 'answers' => 'array', 'score' => 'integer', 'submitted_at' => 'datetime'];
    }
}
