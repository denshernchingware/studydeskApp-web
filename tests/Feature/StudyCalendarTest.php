<?php

use App\Actions\BuildStudyCalendar;
use App\Enums\TimetableMode;
use App\Filament\Pages\StudyCalendar;
use App\Filament\Widgets\StudyCalendarWidget;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', config('app.timezone')));
    $this->student = User::factory()->create();
    $this->term = Semester::factory()->for($this->student)->create(['starts_on' => '2026-12-07', 'ends_on' => '2026-12-31']);
    $this->subject = Subject::factory()->for($this->student)->for($this->term)->create([
        'name' => 'Economics', 'exam_on' => '2026-12-16',
    ]);
    $this->student->timetableModeChanges()->create(['mode' => TimetableMode::Repeating, 'effective_on' => '2026-12-07']);
    $this->student->timetableModeChanges()->create(['mode' => TimetableMode::Weekly, 'effective_on' => '2026-12-21']);
    foreach ([
        ['Repeating lecture', TimetableMode::Repeating, '2026-12-07', null],
        ['Weekly workshop', TimetableMode::Weekly, '2026-12-21', '2026-12-27'],
    ] as [$label, $mode, $from, $until]) {
        TimetableSlot::factory()->for($this->subject)->create([
            'weekday' => 1, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'label' => $label,
            'schedule_mode' => $mode, 'effective_from' => $from, 'effective_until' => $until,
        ]);
    }
});

it('shows the effective timetable and dated exams without mixing modes or other students', function (): void {
    $other = User::factory()->create();
    $otherTerm = Semester::factory()->for($other)->create(['starts_on' => '2026-12-07', 'ends_on' => '2026-12-31']);
    $otherSubject = Subject::factory()->for($other)->for($otherTerm)->create(['name' => 'Private Chemistry', 'exam_on' => '2026-12-16']);
    TimetableSlot::factory()->for($otherSubject)->create(['weekday' => 1, 'effective_from' => '2026-12-07']);

    $days = app(BuildStudyCalendar::class)->forRange($this->student, CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2027-01-04'));
    expect($days['2026-12-14'])->toHaveCount(1)
        ->and($days['2026-12-14'][0]['note'])->toBe('Repeating lecture')
        ->and($days['2026-12-16'])->toHaveCount(1)
        ->and($days['2026-12-16'][0])->toMatchArray(['type' => 'exam', 'name' => 'Economics', 'start' => null])
        ->and($days['2026-12-21'])->toHaveCount(1)
        ->and($days['2026-12-21'][0]['note'])->toBe('Weekly workshop')
        ->and($days['2026-12-28'])->toBeEmpty()
        ->and($days['2027-01-04'])->toBeEmpty();
});

it('opens the Guava calendar page and shows the selected day agenda', function (): void {
    $this->actingAs($this->student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $url = StudyCalendar::getUrl(['day' => '2026-12-21', 'view' => 'month'], isAbsolute: false);
    $this->get($url)->assertOk()->assertSee('Day agenda')->assertSee('Weekly workshop')->assertSee('data-calendar-widget', false);

    Livewire::test(StudyCalendar::class)
        ->assertSet('initialView', 'week')->assertSet('selectedDay', '2026-12-14')
        ->assertSee('Repeating lecture')->assertSee('09:00')->assertDontSee('Weekly workshop')
        ->dispatch('study-calendar-day-selected', day: '2026-12-16')
        ->assertSee('Wednesday, 16 December 2026')->assertSee('No exam time set')
        ->call('selectDay', '2026-02-30')->assertSet('selectedDay', '2026-12-16');
});

it('provides Guava with only visible owner events and the correct date and local times', function (): void {
    $this->actingAs($this->student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $other = User::factory()->create();
    $term = Semester::factory()->for($other)->create(['starts_on' => '2026-12-07', 'ends_on' => '2026-12-31']);
    Subject::factory()->for($other)->for($term)->create(['name' => 'Private exam', 'exam_on' => '2026-12-16']);

    $widget = Livewire::test(StudyCalendarWidget::class, ['focusDate' => '2026-12-14']);
    $instance = $widget->instance();
    expect($instance->getCalendarView()->value)->toBe('timeGridWeek')
        ->and($instance->getOptions()['headerToolbar']['end'])->toBe('timeGridWeek,dayGridMonth,listWeek')
        ->and($instance->getOptions()['views'])->toBe(['timeGridWeek' => ['dayHeaderFormat' => ['weekday' => 'short']]]);

    $events = $instance->getEventsJs([
        'startStr' => '2026-12-14T00:00:00-08:00', 'endStr' => '2026-12-21T00:00:00-08:00', 'tzOffset' => -480,
    ]);
    expect($events)->toHaveCount(2)
        ->and($events[0]['title'])->toBe('Economics')
        ->and($events[0]['start'])->toStartWith('2026-12-14T09:00:00')
        ->and($events[0]['startEditable'])->toBeFalse()
        ->and($events[0]['durationEditable'])->toBeFalse()
        ->and($events[1]['title'])->toBe('Exam: Economics')
        ->and($events[1]['allDay'])->toBeTrue()
        ->and($events[1]['start'])->toStartWith('2026-12-16T00:00:00')
        ->and($events[1]['end'])->toStartWith('2026-12-17T00:00:00')
        ->and($events[1]['extendedProps']['url'])->toContain('day=2026-12-16');

    expect($instance->getEventsJs([
        'startStr' => '2026-01-01', 'endStr' => '2027-01-01', 'tzOffset' => 0,
    ]))->toBeEmpty();
});
