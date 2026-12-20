<?php

namespace App\Filament\Widgets;

use App\Actions\BuildStudyCalendar;
use App\Filament\Pages\StudyCalendar;
use App\Filament\Pages\YoutubeStudyQueue;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Guava\Calendar\Enums\CalendarViewType;
use Guava\Calendar\Filament\CalendarWidget;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Guava\Calendar\ValueObjects\DateClickInfo;
use Guava\Calendar\ValueObjects\FetchInfo;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

class StudyCalendarWidget extends CalendarWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected bool $useFilamentTimezone = true;

    protected bool $dateClickEnabled = true;

    protected bool $eventClickEnabled = true;

    #[Locked]
    public string $focusDate;

    #[Locked]
    public string $initialView = 'week';

    public function getCalendarView(): CalendarViewType
    {
        return match ($this->initialView) {
            'month' => CalendarViewType::DayGridMonth,
            'agenda' => CalendarViewType::ListWeek,
            default => CalendarViewType::TimeGridWeek,
        };
    }

    public function getOptions(): array
    {
        return [
            'date' => $this->focusDate,
            'height' => 'min(70vh, 720px)',
            'scrollTime' => '07:00:00',
            'nowIndicator' => true,
            'views' => [
                'timeGridWeek' => ['dayHeaderFormat' => ['weekday' => 'short']],
            ],
            'headerToolbar' => [
                'start' => 'prev,next today',
                'center' => 'title',
                'end' => 'timeGridWeek,dayGridMonth,listWeek',
            ],
        ];
    }

    public function getEventsJs(array $info): array
    {
        $this->owner();
        $validated = Validator::make($info, [
            'startStr' => ['required', 'string', 'max:40', 'date'],
            'endStr' => ['required', 'string', 'max:40', 'date'],
            'tzOffset' => ['required', 'integer', 'between:-840,840'],
        ])->validate();

        return parent::getEventsJs($validated);
    }

    protected function getEvents(FetchInfo $info): array
    {
        $user = $this->owner();
        $timezone = config('app.timezone');
        $start = $info->start->setTimezone($timezone)->startOfDay();
        $end = $info->end->setTimezone($timezone)->subSecond()->startOfDay();
        if ($start->gt($end) || $start->addDays(45)->lt($end) || $start->year < 1900 || $end->year > 2100) {
            return [];
        }

        $view = $start->addDays(8)->lt($end) ? 'month' : $this->initialView;
        $events = [];
        foreach (app(BuildStudyCalendar::class)->forRange($user, $start, $end) as $day => $items) {
            $date = CarbonImmutable::parse($day, $timezone);
            foreach ($items as $item) {
                $exam = $item['type'] === 'exam';
                $video = $item['type'] === 'youtube';
                $catchUp = $item['type'] === 'catch-up';
                $events[] = CalendarEvent::make()
                    ->title(($exam ? 'Exam: ' : ($video ? 'Video: ' : '')).$item['name'])
                    ->start($exam ? $date : CarbonImmutable::parse($day.' '.$item['start'], $timezone))
                    ->end($exam ? $date->addDay() : CarbonImmutable::parse($day.' '.$item['end'], $timezone))
                    ->timezone($timezone)
                    ->allDay($exam)
                    ->backgroundColor($exam ? '#975026' : ($video ? '#16656b' : ($catchUp ? '#44652d' : '#6947b7')))
                    ->textColor('#ffffff')
                    ->editable(false)
                    ->url($video ? YoutubeStudyQueue::getUrl(isAbsolute: false) : StudyCalendar::getUrl(['day' => $day, 'view' => $view], isAbsolute: false), '_self');
            }
        }

        return $events;
    }

    protected function onDateClick(DateClickInfo $info): void
    {
        $this->owner();
        $this->dispatch('study-calendar-day-selected', day: $info->date->toDateString())->to(StudyCalendar::class);
    }

    // Events are read-only links; this widget never resolves a model from a browser event payload.
    public function onEventClickJs(array $data = [], ?string $action = null): void {}

    private function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        return $user;
    }
}
