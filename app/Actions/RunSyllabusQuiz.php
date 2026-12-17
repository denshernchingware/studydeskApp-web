<?php

namespace App\Actions;

use App\Ai\Agents\GenerateSyllabusQuiz;
use App\Ai\Agents\GradeQuizReasoning;
use App\Models\QuizAttempt;
use App\Models\StudyResource;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Collection;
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

    public const MAX_RESOURCES = 5;

    private const RESOURCE_BUDGET_BYTES = 9000;

    public const FORMATS = [
        QuizAttempt::MULTIPLE_CHOICE => 'Multiple choice',
        QuizAttempt::REASONING => 'Short answer (AI graded)',
    ];

    public function generate(User $user, int $subjectId, array $units, int $count, string $level, bool $focusMisses, string $format = QuizAttempt::MULTIPLE_CHOICE, string $source = 'syllabus', array $resourceIds = []): QuizAttempt
    {
        Validator::make(compact('count', 'level', 'units', 'format', 'source', 'resourceIds'), [
            'count' => ['required', 'integer', 'max:25', Rule::in(self::COUNTS)],
            'level' => ['required', 'in:recall,apply,reason'],
            'format' => ['required', Rule::in([...array_keys(self::FORMATS), QuizAttempt::FILL_IN_THE_BLANK])],
            'source' => ['required', 'in:syllabus,library'],
            'resourceIds' => ['array', 'max:'.self::MAX_RESOURCES],
            'resourceIds.*' => ['required', 'integer', 'min:1', 'distinct'],
            'units' => ['array', 'max:25'],
            'units.*' => ['required', 'integer', 'distinct'],
        ])->validate();

        $library = $source === 'library';
        $subject = $user->subjects()->whereKey($subjectId)->when(! $library, fn ($query) => $query->whereHas('syllabusTopics'))->first();
        if (! $subject) {
            throw ValidationException::withMessages(['subjectId' => $library ? 'Choose one of your saved subjects.' : 'Choose a subject with saved syllabus topics.']);
        }
        $topics = $library ? $this->librarySources($user, $subject, $resourceIds) : $this->syllabusSources($subject, $units);
        $ids = $library ? $topics->keys() : $topics->keys()->shuffle();
        if ($focusMisses && ! $library) {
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
            $screen = app(ScreenStudyDeskAiInput::class);
            if ($library) {
                $screen->requireAllowedWithoutExcerpt('generation', 'library_quiz', (int) $user->id, $subject->name, ...$topics->map(fn (array $topic) => $topic['title']."\n".$topic['excerpt'])->values()->all());
            } else {
                $screen->requireAllowed('generation', 'syllabus_quiz', (int) $user->id, $subject->name, ...$selectedTopicText->all());
            }

            $reasoning = $format === QuizAttempt::REASONING;
            $fillBlank = $format === QuizAttempt::FILL_IN_THE_BLANK;
            $typed = $reasoning || $fillBlank;
            $questions = [];
            $usedPrompts = [];
            $stems = [];
            $canRetry = $typed;
            // Large structured generation can be rejected by the provider. Build the full
            // quiz from smaller batches, and save nothing unless every batch is valid.
            $batches = array_chunk($selected, 5);
            foreach ($batches as $batch) {
                $prompt = json_encode([
                    'subject' => $subject->name,
                    'count' => count($batch),
                    'level' => $level,
                    'topic_ids' => $batch,
                    ($library ? 'library_sources' : 'syllabus_topics') => $topics->only(array_unique($batch))->values()->all(),
                    'avoid_repeating_questions' => array_slice($usedPrompts, -8),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $data = $this->requestBatch($prompt, count($batch), $fillBlank, $reasoning, $library);
                try {
                    $batchQuestions = $this->validateBatch($data, $batch, $fillBlank, $reasoning, $stems);
                } catch (ValidationException $exception) {
                    if (! $canRetry) {
                        throw $exception;
                    }
                    $canRetry = false;
                    $data = $this->requestBatch($prompt, count($batch), $fillBlank, $reasoning, $library);
                    $batchQuestions = $this->validateBatch($data, $batch, $fillBlank, $reasoning, $stems);
                }
                foreach ($batchQuestions as $q) {
                    $usedPrompts[] = Str::limit($q['prompt'], 90);
                    $stems[Str::lower(Str::squish($q['prompt']))] = true;
                    $questions[] = $q;
                }
            }

            foreach ($questions as &$q) {
                $topicId = (int) $q['topic_id'];
                if (! $typed) {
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

    private function syllabusSources(Subject $subject, array $units): Collection
    {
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

        return $topics;
    }

    private function librarySources(User $user, Subject $subject, array $resourceIds): Collection
    {
        $resources = StudyResource::query()
            ->where('user_id', $user->id)
            ->where('extraction_status', 'ready')
            ->where(fn ($query) => $query->where('subject_id', $subject->id)->orWhereNull('subject_id'))
            ->whereKey($resourceIds)
            ->get(['id', 'original_name', 'extracted_text'])
            ->keyBy('id');

        if ($resourceIds === [] || $resources->count() !== count($resourceIds)
            || $resources->contains(fn (StudyResource $resource) => blank($resource->extracted_text))) {
            throw ValidationException::withMessages(['resourceIds' => 'Choose up to five available documents from your Library for this subject.']);
        }

        $budget = intdiv(self::RESOURCE_BUDGET_BYTES, count($resourceIds));

        return collect($resourceIds)->mapWithKeys(function ($id) use ($resources, $budget): array {
            $resource = $resources[$id];
            // Negative source IDs keep Library questions separate from syllabus topics.
            $key = -$resource->id;

            return [$key => [
                'id' => $key,
                'unit' => 'Library',
                'title' => Str::limit($resource->original_name, 120),
                'excerpt' => mb_strcut(trim($resource->extracted_text), 0, $budget, 'UTF-8'),
            ]];
        });
    }

    private function requestBatch(string $prompt, int $count, bool $fillBlank, bool $reasoning, bool $library): array
    {
        try {
            return GenerateSyllabusQuiz::make(questionCount: $count, fillBlank: $fillBlank, reasoning: $reasoning, library: $library)->prompt($prompt, provider: Lab::Groq,
                model: (string) config('ai.providers.groq.models.text.default'), timeout: 20)->toArray();
        } catch (Throwable) {
            throw ValidationException::withMessages(['generation' => 'The quiz generator could not finish. Nothing was saved. Try again in a moment.']);
        }
    }

    private function validateBatch(array $data, array $selected, bool $fillBlank, bool $reasoning, array $stems): array
    {
        $validated = Validator::make($data, [
            'questions' => ['required', 'array', 'size:'.count($selected)],
            'questions.*' => [match (true) {
                $reasoning => 'array:topic_id,prompt,explanation',
                $fillBlank => 'array:topic_id,before_blank,after_blank,accepted_answers,explanation',
                default => 'array:topic_id,prompt,options,correct_index,explanation',
            }],
            'questions.*.topic_id' => ['required', 'integer'],
            'questions.*.explanation' => ['required', 'string', 'max:1400'],
            ...($reasoning ? ['questions.*.prompt' => ['required', 'string', 'max:1200']] : ($fillBlank ? [
                'questions.*.before_blank' => ['present', 'string', 'max:590'],
                'questions.*.after_blank' => ['present', 'string', 'max:590'],
                'questions.*.accepted_answers' => ['required', 'array', 'min:1', 'max:5'],
                'questions.*.accepted_answers.*' => ['required', 'string', 'max:200'],
            ] : [
                'questions.*.prompt' => ['required', 'string', 'max:1200'],
                'questions.*.options' => ['required', 'array', 'size:4'],
                'questions.*.options.*' => ['required', 'string', 'max:500'],
                'questions.*.correct_index' => ['required', 'integer', 'between:0,3'],
            ])),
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
            if ($reasoning) {
                if (preg_match('/_{3,}/', $question['prompt'])) {
                    $this->invalidQuiz();
                }
                $question['type'] = QuizAttempt::REASONING;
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
        if ($attempt->format() === QuizAttempt::REASONING) {
            return $this->submitReasoning($user, $attempt, $answers);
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

    private function submitReasoning(User $user, QuizAttempt $attempt, array $answers): QuizAttempt
    {
        $normalized = [];
        foreach ($attempt->questions as $index => $question) {
            $answer = $answers[$index] ?? null;
            if (! is_string($answer) || ! mb_check_encoding($answer, 'UTF-8') || mb_strlen($answer) > 600
                || strlen($answer) > 1000 || Str::squish($answer) === '') {
                throw ValidationException::withMessages(['answers' => 'Write a short answer for every question (up to 600 characters, or fewer for some scripts).']);
            }
            $normalized[$index] = Str::squish($answer);
        }

        $lock = Cache::lock('grade-quiz:'.$user->id, 300);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['answers' => 'Your quiz is already being graded.']);
        }
        try {
            $attempt = $this->find($user, $attempt->id);
            if ($attempt->submitted_at !== null) {
                return $attempt;
            }

            $limitKey = 'grade-quiz:'.$user->id;
            if (RateLimiter::tooManyAttempts($limitKey, 3)) {
                throw ValidationException::withMessages(['answers' => 'Too many grading requests. Wait a minute and try again.']);
            }
            RateLimiter::hit($limitKey, 60);
            app(ScreenStudyDeskAiInput::class)->requireAllowed('answers', 'syllabus_quiz_grading', (int) $user->id, ...$normalized);

            $questions = $attempt->questions;
            $score = 0;
            foreach (array_chunk($questions, 5, true) as $batch) {
                $items = [];
                foreach ($batch as $index => $question) {
                    $items[] = [
                        'index' => $index,
                        'question' => $question['prompt'],
                        'reference_answer' => $question['explanation'],
                        'student_answer' => $normalized[$index],
                    ];
                }
                foreach ($this->gradeBatch($items, array_keys($batch)) as $index => $grade) {
                    $questions[$index]['grade'] = $grade;
                    $score += (int) $grade['correct'];
                }
            }

            QuizAttempt::query()->where('user_id', $user->id)->whereKey($attempt->id)->whereNull('submitted_at')->update([
                'questions' => json_encode($questions, JSON_THROW_ON_ERROR),
                'answers' => json_encode($normalized, JSON_THROW_ON_ERROR),
                'score' => $score,
                'submitted_at' => now(),
            ]);

            return $this->find($user, $attempt->id);
        } finally {
            $lock->release();
        }
    }

    private function gradeBatch(array $items, array $indexes): array
    {
        $message = 'The AI could not grade every answer. Your quiz was not submitted. Try again.';
        try {
            $payload = json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $data = GradeQuizReasoning::make(count($items))->prompt($payload, provider: Lab::Groq,
                model: (string) config('ai.providers.groq.models.text.default'), timeout: 20)->toArray();
        } catch (Throwable) {
            throw ValidationException::withMessages(['answers' => $message]);
        }

        $validated = Validator::make($data, [
            'grades' => ['required', 'array', 'size:'.count($indexes)],
            'grades.*' => ['array:index,correct,feedback'],
            'grades.*.index' => ['required', 'integer', 'distinct', Rule::in($indexes)],
            'grades.*.correct' => ['required', 'boolean'],
            'grades.*.feedback' => ['required', 'string', 'max:500'],
        ]);
        if ($validated->fails()) {
            throw ValidationException::withMessages(['answers' => $message]);
        }

        $grades = [];
        foreach ($validated->validated()['grades'] as $grade) {
            if (! is_bool($grade['correct'])) {
                throw ValidationException::withMessages(['answers' => $message]);
            }
            $grades[(int) $grade['index']] = ['correct' => $grade['correct'], 'feedback' => $grade['feedback']];
        }

        return $grades;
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
