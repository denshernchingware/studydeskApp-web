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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Enums\Lab;
use Throwable;

class RunSyllabusQuiz
{
    public const LEVELS = ['recall' => 'Recall', 'apply' => 'Apply', 'reason' => 'Reason'];

    public const COUNTS = [5, 10, 15, 20, 25];

    public const FORMATS = [
        QuizAttempt::MULTIPLE_CHOICE => 'Multiple choice',
        QuizAttempt::FILL_IN_THE_BLANK => 'Fill in the blank',
    ];

    public function generate(User $user, int $subjectId, array $units, int $count, string $level, bool $focusMisses, string $format = QuizAttempt::MULTIPLE_CHOICE): QuizAttempt
    {
        Validator::make(compact('count', 'level', 'units', 'format'), [
            'count' => ['required', 'integer', 'max:25', Rule::in(self::COUNTS)],
            'level' => ['required', 'in:recall,apply,reason'],
            'format' => ['required', Rule::in(array_keys(self::FORMATS))],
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
            $selectedTopicText = $topics->only(array_unique($selected))->values()->map(fn (array $topic) => $topic['unit']."\n".$topic['title']);
            app(ScreenStudyDeskAiInput::class)->requireAllowed('generation', 'syllabus_quiz', (int) $user->id, $subject->name, ...$selectedTopicText->all());

            $fillBlank = $format === QuizAttempt::FILL_IN_THE_BLANK;
            $questions = [];
            $usedPrompts = [];
            $stems = [];
            $canRetry = $fillBlank;
            // Large structured generation can be rejected by the provider. Build the full
            // quiz from smaller batches, and save nothing unless every batch is valid.
            $batches = array_chunk($selected, 5);
            foreach ($batches as $batch) {
                $prompt = json_encode([
                    'subject' => $subject->name,
                    'count' => count($batch),
                    'level' => $level,
                    'topic_ids' => $batch,
                    'syllabus_topics' => $topics->only(array_unique($batch))->values()->all(),
                    'avoid_repeating_questions' => array_slice($usedPrompts, -8),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $data = $this->requestBatch($prompt, count($batch), $fillBlank);
                try {
                    $batchQuestions = $this->validateBatch($data, $batch, $fillBlank, $stems);
                } catch (ValidationException $exception) {
                    if (! $canRetry) {
                        throw $exception;
                    }
                    $canRetry = false;
                    $data = $this->requestBatch($prompt, count($batch), $fillBlank);
                    $batchQuestions = $this->validateBatch($data, $batch, $fillBlank, $stems);
                }
                foreach ($batchQuestions as $q) {
                    $usedPrompts[] = Str::limit($q['prompt'], 90);
                    $stems[Str::lower(Str::squish($q['prompt']))] = true;
                    $questions[] = $q;
                }
            }

            foreach ($questions as &$q) {
                $topicId = (int) $q['topic_id'];
                if (! $fillBlank) {
                    $options = collect($q['options'])->map(fn ($option) => Str::lower(Str::squish($option)));
                    if ($options->unique()->count() !== 4 || ! array_is_list($q['options'])) {
                        $this->invalidQuiz();
                    }
                    $indexes = [0, 1, 2, 3];
                    shuffle($indexes);
                    $q['correct_index'] = array_search((int) $q['correct_index'], $indexes, true);
                    $q['options'] = array_map(fn (int $index) => $q['options'][$index], $indexes);
                }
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

    private function requestBatch(string $prompt, int $count, bool $fillBlank): array
    {
        try {
            return GenerateSyllabusQuiz::make(questionCount: $count, fillBlank: $fillBlank)->prompt($prompt, provider: Lab::Groq,
                model: (string) config('ai.providers.groq.models.text.default'), timeout: 20)->toArray();
        } catch (Throwable) {
            throw ValidationException::withMessages(['generation' => 'The quiz generator could not finish. Nothing was saved. Try again in a moment.']);
        }
    }

    private function validateBatch(array $data, array $selected, bool $fillBlank, array $stems): array
    {
        $validated = Validator::make($data, [
            'questions' => ['required', 'array', 'size:'.count($selected)],
            'questions.*' => [$fillBlank ? 'array:topic_id,before_blank,after_blank,accepted_answers,explanation' : 'array:topic_id,prompt,options,correct_index,explanation'],
            'questions.*.topic_id' => ['required', 'integer'],
            'questions.*.explanation' => ['required', 'string', 'max:1400'],
            ...($fillBlank ? [
                'questions.*.before_blank' => ['present', 'string', 'max:590'],
                'questions.*.after_blank' => ['present', 'string', 'max:590'],
                'questions.*.accepted_answers' => ['required', 'array', 'min:1', 'max:5'],
                'questions.*.accepted_answers.*' => ['required', 'string', 'max:200'],
            ] : [
                'questions.*.prompt' => ['required', 'string', 'max:1200'],
                'questions.*.options' => ['required', 'array', 'size:4'],
                'questions.*.options.*' => ['required', 'string', 'max:500'],
                'questions.*.correct_index' => ['required', 'integer', 'between:0,3'],
            ]),
        ]);
        if ($validated->fails()) {
            $this->invalidQuiz();
        }
        $questions = collect($validated->validated()['questions'])->groupBy('topic_id')->map(fn ($questions) => $questions->values()->all())->all();
        $ordered = [];
        foreach ($selected as $topicId) {
            if (empty($questions[$topicId])) {
                $this->invalidQuiz();
            }
            $question = array_shift($questions[$topicId]);
            if ($fillBlank) {
                $before = Str::squish($question['before_blank']);
                $after = Str::squish($question['after_blank']);
                if (($before === '' && $after === '') || preg_match('/_{3,}/', $before.' '.$after) || ! array_is_list($question['accepted_answers'])) {
                    $this->invalidQuiz();
                }
                foreach ($question['accepted_answers'] as $answer) {
                    if (QuizAttempt::normalizeBlankAnswer($answer) === '') {
                        $this->invalidQuiz();
                    }
                }
                $question['prompt'] = trim($before.' ____'.(preg_match('/^[.,?!;:)]/', $after) ? '' : ' ').$after);
                $question['type'] = QuizAttempt::FILL_IN_THE_BLANK;
                unset($question['before_blank'], $question['after_blank']);
            }
            $stem = Str::lower(Str::squish($question['prompt']));
            if (isset($stems[$stem])) {
                $this->invalidQuiz();
            }
            $stems[$stem] = true;
            $ordered[] = $question;
        }

        return $ordered;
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
            if (($question['type'] ?? QuizAttempt::MULTIPLE_CHOICE) === QuizAttempt::FILL_IN_THE_BLANK) {
                if (! is_string($answer) || mb_strlen($answer) > 200 || QuizAttempt::normalizeBlankAnswer($answer) === '') {
                    throw ValidationException::withMessages(['answers' => 'Type an answer of up to 200 characters for every blank.']);
                }
                $answer = Str::squish($answer);
            } else {
                if (! in_array($answer, [0, 1, 2, 3, '0', '1', '2', '3'], true)) {
                    throw ValidationException::withMessages(['answers' => 'Choose an option for every question.']);
                }
                $answer = (int) $answer;
            }
            $normalized[] = $answer;
            $score += (int) QuizAttempt::isCorrect($question, $answer);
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
                if (! QuizAttempt::isCorrect($q, $attempt->answers[$i] ?? null)) {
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
