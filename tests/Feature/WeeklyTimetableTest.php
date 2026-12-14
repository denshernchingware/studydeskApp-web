<?php

use App\Actions\AttendanceStatistics;
use App\Actions\SaveAttendanceRecord;
use App\Actions\SaveTimetableSlot;
use App\Actions\Telegram\BuildWeeklyTelegramSummary;
use App\Actions\Telegram\DispatchDueTelegramReminders;
use App\Ai\Tools\GetStudySchedule;
use App\Enums\AttendanceStatus;
use App\Enums\TimetableMode;
use App\Filament\Pages\Attendance;
use App\Filament\Resources\TimetableSlots\Pages\CreateTimetableSlot;
use App\Filament\Resources\TimetableSlots\Pages\ListTimetableSlots;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Policies\TimetableSlotPolicy;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['study_start_date' => '2026-12-07']);
    $this->semester = Semester::factory()->for($this->user)->create([
        'starts_on' => '2026-12-07', 'ends_on' => '2027-02-01',
    ]);
    $this->user->forceFill(['active_semester_id' => $this->semester->id, 'timetable_mode' => TimetableMode::Weekly])->save();
    $this->economics = Subject::factory()->for($this->user)->for($this->semester)->create(['name' => 'Economics']);
    $this->accounting = Subject::factory()->for($this->user)->for($this->semester)->create(['name' => 'Accounting']);
    $this->fields = ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '10:00'];
    $this->slots = app(SaveTimetableSlot::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-22 11:00', config('app.timezone')));
});

it('creates separate weeks through Filament and filters the timetable by actual occurrence', function (): void {
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    Livewire::test(CreateTimetableSlot::class)
        ->fillForm($this->fields + ['subject_id' => $this->economics->id, 'effective_from' => '2026-12-09'])
        ->call('create')->assertHasNoFormErrors();

    Livewire::test(CreateTimetableSlot::class)
        ->fillForm($this->fields + ['subject_id' => $this->accounting->id, 'effective_from' => '2026-12-14'])
        ->call('create')->assertHasNoFormErrors();

    $old = TimetableSlot::query()->where('subject_id', $this->economics->id)->sole();
    $new = TimetableSlot::query()->where('subject_id', $this->accounting->id)->sole();
    expect($old->effective_from->toDateString())->toBe('2026-12-07')
        ->and($old->effective_until->toDateString())->toBe('2026-12-13')
        ->and($new->effective_until->toDateString())->toBe('2026-12-20');

    Livewire::test(ListTimetableSlots::class)
        ->filterTable('week', ['date' => '2026-12-14'])
        ->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$old]);
    Livewire::test(ListTimetableSlots::class)
        ->filterTable('week', ['date' => '2026-12-21'])
        ->assertCanNotSeeTableRecords([$old, $new]);

    Livewire::test(Attendance::class)
        ->set('selectedDate', '2026-12-07')
        ->tap(fn ($component) => expect(collect($component->instance()->getSessionsProperty())->pluck('slot.id')->all())->toBe([$old->id]))
        ->set('selectedDate', '2026-12-14')
        ->tap(fn ($component) => expect(collect($component->instance()->getSessionsProperty())->pluck('slot.id')->all())->toBe([$new->id]))
        ->set('selectedDate', '2026-12-21')
        ->tap(fn ($component) => expect($component->instance()->getSessionsProperty())->toBe([]));

    expect(fn () => $this->slots->create($this->user, $this->fields + [
        'subject_id' => $this->accounting->id, 'effective_from' => '2026-12-09',
    ]))->toThrow(ValidationException::class, 'overlaps');
});

it('ends a legacy repeating slot without relabeling or losing its old attendance', function (): void {
    $old = TimetableSlot::factory()->for($this->economics)->create([
        'user_id' => $this->user->id, 'weekday' => 1, 'effective_from' => '2026-12-07',
    ]);
    $attendance = app(SaveAttendanceRecord::class);
    $mark = $attendance->set($this->user, $old->id, $this->semester->id, '2026-12-07', AttendanceStatus::Present);
    expect(fn () => $this->slots->update($this->user, $old, $this->fields + [
        'subject_id' => $this->accounting->id, 'effective_until' => '2026-12-13',
    ]))->toThrow(ValidationException::class, 'attendance history');
    expect(app(TimetableSlotPolicy::class)->delete($this->user, $old))->toBeFalse();

    $this->slots->update($this->user, $old, $this->fields + [
        'subject_id' => $this->economics->id, 'effective_until' => '2026-12-13',
    ]);
    $this->slots->create($this->user, $this->fields + [
        'subject_id' => $this->accounting->id, 'effective_from' => '2026-12-14',
    ]);
    expect($mark->fresh()->timetableSlot->subject->name)->toBe('Economics')
        ->and($attendance->set($this->user, $old->id, $this->semester->id, '2026-12-07', AttendanceStatus::Absent)->id)->toBe($mark->id);
    expect(fn () => $attendance->set($this->user, $old->id, $this->semester->id, '2026-12-14', AttendanceStatus::Present))
        ->toThrow(ValidationException::class, 'not scheduled');

    $stats = collect(app(AttendanceStatistics::class)->forSemester($this->user, $this->semester))->keyBy('subject.name');
    expect($stats['Economics']['expected_sessions'])->toBe(1)
        ->and($stats['Economics']['absent'])->toBe(1)
        ->and($stats['Accounting']['expected_sessions'])->toBe(1);
});

it('uses the same weeks for Telegram and the study advisor without sending messages', function (): void {
    Queue::fake();
    foreach ([['2026-12-07', $this->economics], ['2026-12-14', $this->accounting]] as [$date, $subject]) {
        $this->slots->create($this->user, $this->fields + ['subject_id' => $subject->id, 'effective_from' => $date]);
    }
    $this->user->telegramAccount()->create([
        'telegram_user_id' => '100', 'chat_id' => '100', 'linked_at' => now(), 'reminders_enabled' => true,
    ]);

    $timezone = config('app.timezone');
    $reminders = app(DispatchDueTelegramReminders::class);
    foreach (['2026-12-07' => 'Economics', '2026-12-14' => 'Accounting'] as $day => $subject) {
        $rows = $reminders->dispatchDueAt(CarbonImmutable::parse($day.' 08:45', $timezone), dryRun: true);
        expect($rows)->toHaveCount(1)->and($rows[0]['label'])->toContain($subject);
    }
    expect($reminders->dispatchDueAt(CarbonImmutable::parse('2026-12-21 08:45', $timezone), dryRun: true))->toBe([]);
    Queue::assertNothingPushed();

    $summary = app(BuildWeeklyTelegramSummary::class);
    foreach (['2026-12-07' => 'Economics', '2026-12-14' => 'Accounting'] as $day => $subject) {
        $rows = $summary->build($this->user, $this->semester, CarbonImmutable::parse($day, $timezone));
        expect($rows['expected'])->toBe(1)
            ->and(collect($rows['subjects'])->where('expected', 1)->pluck('name')->all())->toBe([$subject]);
    }
    expect($summary->build($this->user, $this->semester, CarbonImmutable::parse('2026-12-21', $timezone))['expected'])->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-08 08:00', $timezone));
    $schedule = new GetStudySchedule($this->user, $this->semester);
    $result = json_decode((string) $schedule->handle(new Request(['days' => 14])), true, flags: JSON_THROW_ON_ERROR);
    expect(collect($result['sessions'])->pluck('subject')->all())->toBe(['Accounting']);
});

it('defaults to all weekdays in order and filters a day without losing the selected week', function (): void {
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $slot = fn (int $day, string $week, string $time, string $label): TimetableSlot => TimetableSlot::factory()
        ->for($this->economics)->create([
            'weekday' => $day, 'effective_from' => $week, 'effective_until' => CarbonImmutable::parse($week)->addDays(6)->toDateString(),
            'schedule_mode' => TimetableMode::Weekly, 'start_time' => $time, 'end_time' => '18:00:00', 'label' => $label,
        ]);
    $sunday = $slot(0, '2026-12-07', '08:00:00', 'Sunday slot');
    $newMonday = $slot(1, '2026-12-14', '08:00:00', 'New week Monday');
    $tuesday = $slot(2, '2026-12-07', '08:00:00', 'Tuesday slot');
    $late = $slot(1, '2026-12-07', '12:00:00', 'Old week later Monday');
    $early = $slot(1, '2026-12-07', '09:00:00', 'Old week earlier Monday');

    Livewire::test(ListTimetableSlots::class)
        ->assertSet('activeTab', 'all')
        ->assertSet('tableRecordsPerPage', 7)
        ->tap(fn ($component) => expect($component->instance()->getTable()->getPaginationPageOptions())->toBe([7, 14, 21]))
        ->assertCanSeeTableRecords([$early, $late, $newMonday, $tuesday, $sunday], inOrder: true)
        ->set('activeTab', 'mon')
        ->assertCanNotSeeTableRecords([$sunday, $tuesday])
        ->assertCanSeeTableRecords([$early, $late, $newMonday], inOrder: true)
        ->filterTable('week', ['date' => '2026-12-14'])
        ->assertCanSeeTableRecords([$newMonday])
        ->assertCanNotSeeTableRecords([$early, $late])
        ->removeTableFilter('week')
        ->set('activeTab', 'sun')
        ->assertCanSeeTableRecords([$sunday])
        ->assertCanNotSeeTableRecords([$early, $tuesday]);
});
