<?php

namespace App\Filament\Pages;

use App\Actions\BuildStudyCalendar;
use App\Filament\Resources\Subjects\SubjectResource;
use App\Filament\Resources\TimetableSlots\TimetableSlotResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class StudyCalendar extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Calendar';

    protected static ?string $title = 'Calendar';

    protected static string|\UnitEnum|null $navigationGroup = 'Planning';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'calendar';

    protected string $view = 'filament.pages.study-calendar';

    #[Locked]
    public string $selectedDay;

    #[Locked]
    public string $initialView;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isBlocked();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->selectedDay = CarbonImmutable::today(config('app.timezone'))->toDateString();
        $requested = request()->query('day');
        if (is_string($requested)) {
            $this->selectDay($requested);
        }

        $view = request()->query('view');
        $this->initialView = in_array($view, ['week', 'month', 'agenda'], true) ? $view : 'week';
    }

    #[On('study-calendar-day-selected')]
    public function selectDay(string $day): void
    {
        abort_unless(static::canAccess(), 403);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)) {
            return;
        }

        [$year, $month, $date] = array_map(intval(...), explode('-', $day));
        if ($year >= 1900 && $year <= 2100 && checkdate($month, $date, $year)) {
            $this->selectedDay = $day;
        }
    }

    protected function getViewData(): array
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);
        $date = CarbonImmutable::parse($this->selectedDay, config('app.timezone'));

        return [
            'agendaDate' => $date->format('l, j F Y'),
            'agenda' => app(BuildStudyCalendar::class)->forRange($user, $date, $date)[$this->selectedDay],
            'timetableUrl' => TimetableSlotResource::getUrl('index'),
            'subjectsUrl' => SubjectResource::getUrl('index'),
        ];
    }
}
