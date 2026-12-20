<?php

namespace App\Filament\Pages;

use App\Actions\BuildStudyReplan;
use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class StudyReplan extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 42;

    protected static ?string $title = 'Replan';

    protected static ?string $slug = 'replan';

    protected string $view = 'filament.pages.study-replan';

    public ?int $semesterId = null;

    public array $settings = [
        'deadline' => '',
        'from' => '18:00',
        'to' => '21:00',
        'dailyMinutes' => 30,
        'lessonMinutes' => 30,
        'blockMinutes' => 15,
        'target' => 75,
    ];

    public array $starts = [];

    #[Locked]
    public array $preview = [];

    #[Locked]
    public array $approvedSettings = [];

    #[Locked]
    public ?int $previewSemesterId = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isBlocked();
    }

    public function mount(): void
    {
        $owner = $this->owner();
        $requested = request()->integer('semester');
        $this->semesterId = $owner->semesters()->find($requested ?: $owner->active_semester_id)?->id;
        $this->settings['deadline'] = CarbonImmutable::today(config('app.timezone'))->addDays(13)->toDateString();
    }

    public function generate(BuildStudyReplan $replan): void
    {
        $this->reset('preview', 'starts', 'approvedSettings', 'previewSemesterId');
        $validated = $this->validatedSettings();
        $semester = $this->semester();
        $this->preview = $replan->preview($this->owner(), $semester, $validated);
        $this->approvedSettings = $validated;
        $this->starts = array_column($this->preview['rows'], 'starts');
        $this->previewSemesterId = $semester->id;
    }

    public function approve(BuildStudyReplan $replan): void
    {
        $this->owner();
        $rows = $this->preview['rows'] ?? [];
        if ($rows === [] || $this->previewSemesterId !== $this->semesterId || $this->approvedSettings !== $this->validatedSettings()) {
            throw ValidationException::withMessages(['plan' => 'Generate a new preview before approving.']);
        }
        $this->validate([
            'starts' => ['required', 'array', 'size:'.count($rows)],
            'starts.*' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);
        if (array_keys($this->starts) !== array_keys($rows)) {
            throw ValidationException::withMessages(['plan' => 'The preview is incomplete. Generate it again.']);
        }
        $count = $replan->approve($this->owner(), $this->semester(), $this->approvedSettings, $rows, $this->starts);
        $this->reset('preview', 'starts', 'approvedSettings', 'previewSemesterId');
        Notification::make()->title("Saved {$count} catch-up blocks")->body('They’re now in Calendar, Task Manager, and the daily Telegram schedule.')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['semesters' => $this->owner()->semesters()->orderByDesc('starts_on')->pluck('name', 'id')];
    }

    private function semester(): Semester
    {
        return $this->owner()->semesters()->find($this->semesterId)
            ?? throw ValidationException::withMessages(['semesterId' => 'Choose one of your semesters.']);
    }

    private function validatedSettings(): array
    {
        $today = CarbonImmutable::today(config('app.timezone'));

        return $this->validate([
            'settings.deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays(44)->toDateString()],
            'settings.from' => ['required', 'date_format:H:i'],
            'settings.to' => ['required', 'date_format:H:i', 'after:settings.from'],
            'settings.dailyMinutes' => ['required', 'integer', Rule::in([15, 30, 45, 60, 90, 120])],
            'settings.lessonMinutes' => ['required', 'integer', Rule::in([15, 30, 45, 60, 90])],
            'settings.blockMinutes' => ['required', 'integer', Rule::in([15, 30, 45, 60])],
            'settings.target' => ['required', 'integer', 'between:1,100'],
        ])['settings'];
    }

    private function owner(): User
    {
        abort_unless(static::canAccess(), 403);

        return Filament::auth()->user();
    }
}
