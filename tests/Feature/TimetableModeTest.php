<?php

use App\Actions\AttendanceStatistics;
use App\Actions\SaveAttendanceRecord;
use App\Enums\AttendanceStatus;
use App\Enums\TimetableMode;
use App\Filament\Resources\TimetableSlots\Pages\CreateTimetableSlot;
use App\Filament\Resources\TimetableSlots\Pages\ListTimetableSlots;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('asks for the owners timetable mode before creating slots and keeps the selection private', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($owner)->withoutVite()->get('/admin/timetable-slots/create')->assertRedirect('/admin/timetable-slots');
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(ListTimetableSlots::class)->assertSee('Choose a timetable mode before adding classes.')
        ->call('setTimetableMode', 'wrong')->assertHasErrors('mode')
        ->call('setTimetableMode', 'repeating')->assertRedirect('/admin/timetable-slots');
    expect($owner->fresh()->timetable_mode)->toBe(TimetableMode::Repeating)
        ->and($other->fresh()->timetable_mode)->toBeNull();
});

it('creates repeating slots without changing existing dates, marks, or attendance calculations when switching modes', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 07:00', config('app.timezone')));
    $owner = User::factory()->create(['study_start_date' => '2026-12-07']);
    $semester = Semester::factory()->for($owner)->create(['starts_on' => '2026-12-07', 'ends_on' => '2027-02-01']);
    $owner->forceFill(['active_semester_id' => $semester->id, 'timetable_mode' => TimetableMode::Repeating])->save();
    $subject = Subject::factory()->for($owner)->for($semester)->create(['name' => 'Mode fixture subject']);
    $dated = TimetableSlot::factory()->for($subject)->create([
        'weekday' => 1, 'effective_from' => '2026-12-07', 'effective_until' => '2026-12-13',
    ]);
    $mark = app(SaveAttendanceRecord::class)->set($owner, $dated->id, $semester->id, '2026-12-07', AttendanceStatus::Present);
    $this->actingAs($owner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(CreateTimetableSlot::class)->assertSee('Starts on')->assertDontSee('Week of')
        ->fillForm(['subject_id' => $subject->id, 'weekday' => 1, 'effective_from' => '2026-12-14',
            'start_time' => '09:00', 'end_time' => '10:00'])->call('create')->assertHasNoFormErrors();
    $recurring = $owner->timetableSlots()->whereNull('effective_until')->sole();
    expect($recurring->occursOn(CarbonImmutable::parse('2026-12-14')))->toBeTrue()
        ->and($recurring->occursOn(CarbonImmutable::parse('2026-12-21')))->toBeTrue();
    Livewire::test(ListTimetableSlots::class)->assertCanSeeTableRecords([$recurring])->assertCanNotSeeTableRecords([$dated])
        ->assertDontSee('Week of');

    $before = app(AttendanceStatistics::class)->totalsForSemester($owner, $semester);
    Livewire::test(ListTimetableSlots::class)->call('setTimetableMode', 'weekly')->assertRedirect('/admin/timetable-slots');
    expect(app(AttendanceStatistics::class)->totalsForSemester($owner->fresh(), $semester))->toBe($before)
        ->and($dated->fresh()->effective_until->toDateString())->toBe('2026-12-13')
        ->and($mark->fresh()->status)->toBe(AttendanceStatus::Present);
    Livewire::test(CreateTimetableSlot::class)->assertSee('Week of');
    Livewire::test(ListTimetableSlots::class)->assertCanSeeTableRecords([$dated])->assertCanNotSeeTableRecords([$recurring]);
});

it('uses exactly one timetable per week after switching and preserves both closed periods', function (): void {
    $clock = fn (string $date) => CarbonImmutable::parse($date, config('app.timezone'));
    $this->travelTo($clock('2026-12-07 07:00'));
    $user = User::factory()->create(['study_start_date' => '2026-12-07']);
    $semester = Semester::factory()->for($user)->create(['starts_on' => '2026-12-07', 'ends_on' => '2027-02-01']);
    $user->forceFill(['active_semester_id' => $semester->id])->save();
    $maths = Subject::factory()->for($user)->for($semester)->create(['name' => 'Maths']);
    $accounts = Subject::factory()->for($user)->for($semester)->create(['name' => 'Accounts']);
    $user->telegramAccount()->create([
        'telegram_user_id' => '505', 'chat_id' => '505', 'linked_at' => now(), 'reminders_enabled' => true,
    ]);

    $this->actingAs($user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $select = fn (string $mode) => Livewire::test(ListTimetableSlots::class)
        ->call('setTimetableMode', $mode)->assertRedirect('/admin/timetable-slots');
    $select('repeating');
    $slots = app(\App\Actions\SaveTimetableSlot::class);
    $marks = app(SaveAttendanceRecord::class);
    $base = ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '10:00'];
    $repeating = $slots->create($user, $base + ['subject_id' => $maths->id, 'effective_from' => '2026-12-07']);
    $this->travelTo($clock('2026-12-07 11:00'));
    $priorMark = $marks->set($user, $repeating->id, $semester->id, '2026-12-07', AttendanceStatus::Present);
    $stats = app(AttendanceStatistics::class);
    $before = $stats->totalsForSemester($user->fresh(), $semester);
    $select('weekly');
    expect($user->fresh()->timetableModeOn($clock('2026-12-13')))->toBe(TimetableMode::Repeating)
        ->and($user->fresh()->timetableModeOn($clock('2026-12-14')))->toBe(TimetableMode::Weekly)
        ->and($stats->totalsForSemester($user->fresh(), $semester))->toBe($before);

    $weekly = $slots->create($user, $base + ['subject_id' => $accounts->id, 'effective_from' => '2026-12-14']);
    $scheduled = fn (string $date) => $user->timetableSlots()->scheduledOn($clock($date))->pluck('id')->all();
    expect($scheduled('2026-12-07'))->toBe([$repeating->id])
        ->and($scheduled('2026-12-14'))->toBe([$weekly->id])
        ->and($scheduled('2026-12-21'))->toBe([]);
    Livewire::test(ListTimetableSlots::class)->assertSee('Mon, Dec 14, 2026')
        ->assertCanSeeTableRecords([$weekly])->assertCanNotSeeTableRecords([$repeating])
        ->filterTable('week', ['date' => '2026-12-21'])->assertSee('No timetable set');

    $this->travelTo($clock('2026-12-14 11:00'));
    expect(fn () => $marks->set($user, $repeating->id, $semester->id, '2026-12-14', AttendanceStatus::Present))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'not scheduled');
    $middleMark = $marks->set($user, $weekly->id, $semester->id, '2026-12-14', AttendanceStatus::Absent);
    $bothWeeks = $stats->totalsForSemester($user->fresh(), $semester);
    expect($bothWeeks)->toMatchArray(['expected' => 2, 'present' => 1, 'absent' => 1, 'rate' => 50.0]);
    $futureWeekly = $slots->create($user, $base + ['subject_id' => $accounts->id, 'effective_from' => '2026-12-21']);

    $select('repeating');
    expect($stats->totalsForSemester($user->fresh(), $semester))->toBe($bothWeeks)
        ->and($scheduled('2026-12-14'))->toBe([$weekly->id])
        ->and($scheduled('2026-12-21'))->toBe([$repeating->id])
        ->and($futureWeekly->fresh()->occursOn($clock('2026-12-21')))->toBeFalse()
        ->and($priorMark->fresh()->status)->toBe(AttendanceStatus::Present)
        ->and($middleMark->fresh()->status)->toBe(AttendanceStatus::Absent);

    $this->travelTo($clock('2026-12-21 11:00'));
    expect($stats->totalsForSemester($user->fresh(), $semester))
        ->toMatchArray(['expected' => 3, 'present' => 1, 'absent' => 1, 'unmarked' => 1]);
    $reminders = app(\App\Actions\Telegram\DispatchDueTelegramReminders::class);
    expect(collect($reminders->dispatchDueAt($clock('2026-12-14 08:45'), dryRun: true))->pluck('label')->first())->toContain('Accounts')
        ->and(collect($reminders->dispatchDueAt($clock('2026-12-21 08:45'), dryRun: true))->pluck('label')->first())->toContain('Maths');
});

it('cancels a pending switch without rewriting earlier modes', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', config('app.timezone')));
    $user = User::factory()->create();
    $action = app(\App\Actions\SetTimetableMode::class);
    $action->set($user, TimetableMode::Repeating);
    $action->set($user, TimetableMode::Weekly);
    $action->set($user, TimetableMode::Weekly);
    expect($user->timetableModeChanges()->count())->toBe(2);
    $action->set($user, TimetableMode::Repeating);
    expect($user->timetableModeChanges()->count())->toBe(1)
        ->and($user->fresh()->timetableModeOn(CarbonImmutable::parse('2026-12-14')))->toBe(TimetableMode::Repeating);
});
