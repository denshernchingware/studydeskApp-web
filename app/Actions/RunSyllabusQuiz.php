<?php

namespace App\Actions;

use App\Ai\Agents\GenerateSyllabusQuiz;
use App\Models\QuizAttempt;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Enums\Lab;
use Throwable;

class RunSyllabusQuiz
{
    public const LEVELS = ['recall' => 'Recall', 'apply' => 'Apply', 'reason' => 'Reason'];

    public const COUNTS = [5, 10, 15];

    public function generate(User $user, int $subjectId, array $units, int $count, string $level, bool $focusMisses): QuizAttempt
    {
        Validator::make(compact('count', 'level', 'units'), [
            'count' => ['required', 'in:5,10,15'],
            'level' => ['required', 'in:recall,apply,reason'],
            'units' => ['array', 'max:25'],
            'units.*' => ['required', 'integer', 'distinct'],
        ])->validate();

        $subject = $user->subjects()->whereKey($subjectId)->whereHas('syllabusTopics')->first();
        if (! $subject) {
            throw ValidationException::withMessages(['subjectId' => 'Choose a subject with saved syllabus topics.']);
        }
        $scope = $subject->syllabusUnits()->whereHas('topics')->with('topics')->get();
        if (array_diff($units, $scope->modelKeys())) {
            throw ValidationException::withMessages(['units' => 'Select units that belong to this subject.']);
        }
        $topics = $scope->when($units !== [], fn ($items) => $items->whereIn('id', $units))
            ->flatMap(fn ($unit) => $unit->topics->map(fn ($topic) => [
                'id' => $topic->id, 'unit' => $unit->title, 'title' => $topic->title,
            ]))->keyBy('id');
        if ($topics->isEmpty()) {
            throw ValidationException::withMessages(['units' => 'These units have no saved topics.']);
        }

        $ids = $topics->keys()->shuffle();
        if ($focusMisses) {
            $misses = $this->recentMisses($user, $subject);
            $ids = $ids->sortByDesc(fn ($id) => $misses[$id] ?? 0)->values();
        }
        $selected = [];
        for ($i = 0; $i < $count; $i++) {
            $selected[] = $ids[$i % $ids->count()];
        }

        $lock = Cache::lock('generate-quiz:'.$user->id, 90);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['generation' => 'A quiz is already being generated.']);
        }
        try {
            $key = 'quiz-generation:'.$user->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw ValidationException::withMessages(['generation' => 'Too many requests. Wait a minute and try again.']);
            }
            RateLimiter::hit($key, 60);
            $prompt = json_encode([
                'subject' => $subject->name,
                'count' => $count,
                'level' => $level,
                'topic_ids' => $selected,
                'syllabus_topics' => $topics->only(array_unique($selected))->values()->all(),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            try {
                $data = GenerateSyllabusQuiz::make()->prompt($prompt, provider: Lab::Groq,
                    model: (string) config('ai.providers.groq.models.text.default'), timeout: 45)->toArray();
            } catch (Throwable) {
                throw ValidationException::withMessages(['generation' => 'Could not reach the quiz generator. Try again in a moment.']);
            }
            $validated = Validator::make($data, [
                'questions' => ['required', 'array', 'size:'.$count],
                'questions.*' => ['array:topic_id,prompt,options,correct_index,explanation'],
                'questions.*.topic_id' => ['required', 'integer'],
                'questions.*.prompt' => ['required', 'string', 'max:1200'],
                'questions.*.options' => ['required', 'array', 'size:4'],
                'questions.*.options.*' => ['required', 'string', 'max:500'],
                'questions.*.correct_index' => ['required', 'integer', 'between:0,3'],
                'questions.*.explanation' => ['required', 'string', 'max:1400'],
            ]);
            if ($validated->fails()) {
                $this->invalidQuiz();
            }
            $questions = array_values($validated->validated()['questions']);
            $stems = [];
            foreach ($questions as $i => &$q) {
                $topicId = (int) $q['topic_id'];
                $stem = Str::lower(Str::squish($q['prompt']));
                $options = collect($q['options'])->map(fn ($option) => Str::lower(Str::squish($option)));
                if ($topicId !== (int) $selected[$i] || isset($stems[$stem]) || $options->unique()->count() !== 4 || ! array_is_list($q['options'])) {
                    $this->invalidQuiz();
                }
                $stems[$stem] = true;
                $indexes = [0, 1, 2, 3];
                shuffle($indexes);
                $q['correct_index'] = array_search((int) $q['correct_index'], $indexes, true);
                $q['options'] = array_map(fn (int $index) => $q['options'][$index], $indexes);
                $q['topic_id'] = $topicId;
                $q['topic_title'] = $topics[$topicId]['title'];
                $q['unit_title'] = $topics[$topicId]['unit'];
            }
            unset($q);

            return QuizAttempt::create([
                'user_id' => $user->id, 'subject_id' => $subject->id, 'level' => $level, 'questions' => $questions,
            ]);
        } finally {
            $lock->release();
        }
    }

    public function find(User $user, int $id): QuizAttempt
    {
        return QuizAttempt::query()->where('user_id', $user->id)->with('subject')->findOrFail($id);
    }

    public function submit(User $user, int $id, array $answers): QuizAttempt
    {
        $attempt = $this->find($user, $id);
        if ($attempt->submitted_at !== null) {
            return $attempt;
        }
        $questions = $attempt->questions;
        if (count($answers) !== count($questions)) {
            throw ValidationException::withMessages(['answers' => 'Answer every question before submitting.']);
        }
        $normalized = [];
        $score = 0;
        foreach ($questions as $i => $question) {
            $answer = $answers[$i] ?? null;
            if (! in_array($answer, [0, 1, 2, 3, '0', '1', '2', '3'], true)) {
                throw ValidationException::withMessages(['answers' => 'Choose an option for every question.']);
            }
            $normalized[] = (int) $answer;
            $score += (int) ((int) $answer === $question['correct_index']);
        }
        // Only the first submission wins, including concurrent clicks.
        QuizAttempt::query()->where('user_id', $user->id)->whereKey($id)->whereNull('submitted_at')->update([
            'answers' => json_encode($normalized, JSON_THROW_ON_ERROR), 'score' => $score, 'submitted_at' => now(),
        ]);

        return $this->find($user, $id);
    }

    private function recentMisses(User $user, Subject $subject): array
    {
        $misses = [];
        $attempts = QuizAttempt::query()->where('user_id', $user->id)->where('subject_id', $subject->id)
            ->whereNotNull('submitted_at')->latest('submitted_at')->latest('id')->limit(12)->get();
        foreach ($attempts as $attempt) {
            foreach ($attempt->questions as $i => $q) {
                if (($attempt->answers[$i] ?? null) !== $q['correct_index']) {
                    $misses[$q['topic_id']] = ($misses[$q['topic_id']] ?? 0) + 1;
                }
            }
        }

        return $misses;
    }

    private function invalidQuiz(): never
    {
        throw ValidationException::withMessages(['generation' => 'The AI returned an incomplete or invalid quiz. No attempt was created. Try again.']);
    }
}
