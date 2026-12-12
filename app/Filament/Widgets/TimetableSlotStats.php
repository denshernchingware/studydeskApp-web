<?php

namespace App\Filament\Widgets;

use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Reactive;

class TimetableSlotStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Weekly timetable summary';

    /**
     * @var array<string, mixed> | null
     */
    #[Reactive]
    public ?array $tableFilters = null;

    public function updatedTableFilters(): void
    {
        $this->cachedStats = null;
    }

    protected function getStats(): array
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return $this->emptyStats();
        }

        $selectedSemesterId = data_get($this->tableFilters, 'semester.value');
        $semesterId = filled($selectedSemesterId)
            ? $selectedSemesterId
            : $user->active_semester_id;

        if ($semesterId === null) {
            return $this->emptyStats();
        }

        $semester = $user->semesters()->whereKey($semesterId)->first();

        if ($semester === null) {
            return $this->emptyStats();
        }

        $slots = TimetableSlot::query()
            ->where('user_id', $user->getKey())
            ->whereHas('subject', fn ($query) => $query
                ->where('user_id', $user->getKey())
                ->where('semester_id', $semester->getKey()));

        $weekDate = data_get($this->tableFilters, 'week.date');
        $today = CarbonImmutable::today(config('app.timezone'));
        $latest = $user->timetableModeChanges->first()?->effective_on;
        $defaultDate = $latest ? $today->max($latest) : $today;
        $weekStart = (filled($weekDate) ? CarbonImmutable::parse($weekDate) : $defaultDate)
            ->startOfWeek(CarbonInterface::MONDAY);
        $weekEnd = $weekStart->addDays(6);
        $start = $weekStart->max(CarbonImmutable::parse($semester->starts_on->toDateString()));
        $end = $weekEnd->min(CarbonImmutable::parse($semester->ends_on->toDateString()));
        if ($start->gt($end)) {
            return $this->emptyStats();
        }

        $slots->scheduledDuringWeek($start, $end);
        $weekLabel = $weekStart->format('M j').' – '.$weekEnd->format('M j');

        $slotCount = (clone $slots)->count();
        $subjectCount = (clone $slots)->distinct()->count('subject_id');
        $weeklyMinutes = (clone $slots)
            ->get(['start_time', 'end_time'])
            ->sum(function (TimetableSlot $slot): int {
                $startTime = CarbonImmutable::parse($slot->start_time);
                $endTime = CarbonImmutable::parse($slot->end_time);

                return intdiv($endTime->getTimestamp() - $startTime->getTimestamp(), 60);
            });

        return [
            Stat::make('Weekly slots', $slotCount)
                ->description($weekLabel),
            Stat::make('Subjects scheduled', $subjectCount)
                ->description($weekLabel),
            Stat::make('Weekly hours', number_format($weeklyMinutes / 60, 1).' hrs')
                ->description($weekLabel),
        ];
    }

    /**
     * @return array<Stat>
     */
    private function emptyStats(): array
    {
        return [
            Stat::make('Weekly slots', 0),
            Stat::make('Subjects scheduled', 0),
            Stat::make('Weekly hours', '0.0 hrs'),
        ];
    }
}
