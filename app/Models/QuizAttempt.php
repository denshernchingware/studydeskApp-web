<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'subject_id', 'level', 'questions'])]
class QuizAttempt extends Model
{
    public const MULTIPLE_CHOICE = 'multiple_choice';

    public const FILL_IN_THE_BLANK = 'fill_in_the_blank';

    public const REASONING = 'reasoning';

    protected $hidden = ['questions', 'answers'];

    public function format(): string
    {
        return $this->questions[0]['type'] ?? self::MULTIPLE_CHOICE;
    }

    public static function normalizeBlankAnswer(string $answer): string
    {
        return Str::lower(Str::squish($answer));
    }

    public static function isCorrect(array $question, mixed $answer): bool
    {
        $type = $question['type'] ?? self::MULTIPLE_CHOICE;
        if ($type === self::REASONING) {
            return ($question['grade']['correct'] ?? false) === true;
        }

        if ($type === self::FILL_IN_THE_BLANK) {
            if (! is_string($answer)) {
                return false;
            }

            $accepted = array_map(self::normalizeBlankAnswer(...), $question['accepted_answers']);

            return in_array(self::normalizeBlankAnswer($answer), $accepted, true);
        }

        return $answer === $question['correct_index'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected function casts(): array
    {
        return ['questions' => 'array', 'answers' => 'array', 'score' => 'integer', 'submitted_at' => 'datetime'];
    }
}
