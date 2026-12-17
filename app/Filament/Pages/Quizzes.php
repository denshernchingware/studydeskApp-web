<?php

namespace App\Filament\Pages;

use App\Actions\RunSyllabusQuiz;
use App\Models\QuizAttempt;
use App\Models\StudyResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

class Quizzes extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Quizzes';

    protected static string|\UnitEnum|null $navigationGroup = 'Study tools';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'quizzes';

    protected string $view = 'filament.pages.quizzes';

    public int $subjectId = 0;

    public array $units = [];

    public string $source = 'syllabus';

    public array $resourceIds = [];

    public int $count = 5;

    public string $level = 'recall';

    public string $format = QuizAttempt::MULTIPLE_CHOICE;

    public bool $focusMisses = false;

    public array $answers = [];

    #[Locked]
    public ?int $attemptId = null;

    #[Locked]
    public bool $showScore = false;

    public static function canAccess(): bool
    {
        return Filament::auth()->user() instanceof User;
    }

    public function updatedSubjectId(): void
    {
        $this->reset('units', 'resourceIds');
        $this->resetValidation();
    }

    public function updatedSource(): void
    {
        $this->reset('subjectId', 'units', 'resourceIds', 'focusMisses');
        $this->resetValidation();
    }

    public function generate(RunSyllabusQuiz $quiz): void
    {
        $this->resetValidation();
        if ($this->attemptId !== null) {
            return;
        }
        $attempt = $quiz->generate($this->owner(), $this->subjectId, $this->units, $this->count, $this->level, $this->focusMisses, $this->format, $this->source, $this->resourceIds);
        $this->openAttempt($attempt->id, $quiz);
    }

    public function openAttempt(int $id, RunSyllabusQuiz $quiz): void
    {
        $attempt = $quiz->find($this->owner(), $id);
        $this->attemptId = $attempt->id;
        $this->showScore = false;
        $this->answers = $attempt->answers ?? [];
        $this->resetValidation();
    }

    public function submitQuiz(RunSyllabusQuiz $quiz): void
    {
        abort_if($this->attemptId === null, 404);
        $attempt = $quiz->submit($this->owner(), $this->attemptId, $this->answers);
        $this->answers = $attempt->answers;
        $this->showScore = true;
        $this->resetValidation();
    }

    public function revealAnswers(): void
    {
        $this->showScore = false;
    }

    public function newQuiz(): void
    {
        $this->reset('attemptId', 'answers', 'showScore');
        $this->resetValidation();
    }

    protected function getViewData(): array
    {
        $owner = $this->owner();
        $library = $this->source === 'library';
        $subjects = $owner->subjects()->when(! $library, fn ($query) => $query->whereHas('syllabusTopics'))->orderBy('name')->get(['id', 'name']);
        $subject = $subjects->firstWhere('id', $this->subjectId);
        $attempt = $this->attemptId !== null ? app(RunSyllabusQuiz::class)->find($owner, $this->attemptId) : null;
        $submitted = $attempt?->submitted_at !== null;
        $questions = array_map(fn (array $q): array => $submitted && ! $this->showScore ? $q : [
            'prompt' => $q['prompt'], 'type' => $q['type'] ?? QuizAttempt::MULTIPLE_CHOICE, 'options' => $q['options'] ?? [],
        ], $attempt?->questions ?? []);

        return [
            'subjects' => $subjects,
            'availableResources' => $library && $subject && $this->attemptId === null
                ? StudyResource::query()->where('user_id', $owner->id)->where('extraction_status', 'ready')
                    ->where(fn ($query) => $query->where('subject_id', $subject->id)->orWhereNull('subject_id'))
                    ->orderBy('original_name')->get(['id', 'original_name'])
                : collect(),
            'availableUnits' => ($library ? null : $subject)?->syllabusUnits()->whereHas('topics')->get(['id', 'title']) ?? collect(),
            'levels' => RunSyllabusQuiz::LEVELS, 'counts' => RunSyllabusQuiz::COUNTS, 'formats' => RunSyllabusQuiz::FORMATS,
            'formatLabels' => RunSyllabusQuiz::FORMATS + [QuizAttempt::FILL_IN_THE_BLANK => 'Fill in the blank'],
            'fillBlank' => $attempt?->format() === QuizAttempt::FILL_IN_THE_BLANK,
            'reasoning' => $attempt?->format() === QuizAttempt::REASONING,
            'attempt' => $attempt, 'submitted' => $submitted, 'questions' => $questions,
            'history' => QuizAttempt::query()->where('user_id', $owner->id)->with('subject:id,name')->latest('id')->limit(20)->get(),
        ];
    }

    private function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
