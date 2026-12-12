<?php

use App\Actions\SaveAttendanceRecord;
use App\Actions\Telegram\DispatchDueTelegramReminders;
use App\Enums\AttendanceStatus;
use App\Filament\Pages\Attendance;
use App\Filament\Resources\Subjects\Pages\ListSubjects;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create(['study_start_date' => '2026-12-07']);
    $this->semester = Semester::factory()->for($this->user)->create([
        'starts_on' => '2026-12-07', 'ends_on' => '2027-02-01',
    ]);
    $this->user->forceFill(['active_semester_id' => $this->semester->id])->save();
    $this->subject = Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Economics', 'required_sessions' => 5,
    ]);
    $this->slot = TimetableSlot::factory()->for($this->subject)->create([
        'weekday' => 1, 'effective_from' => '2026-12-07',
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 11:00', config('app.timezone')));
});

it('can complete and reopen a syllabus from Subjects without changing attendance history', function (): void {
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $attendance = app(SaveAttendanceRecord::class);
    $mark = $attendance->set($this->user, $this->slot->id, $this->semester->id, '2026-12-07', AttendanceStatus::Present);
    expect($this->subject->fresh()->syllabus_completed)->toBeFalse();

    $subjects = Livewire::test(ListSubjects::class)->assertSee('Syllabus complete');
    $subjects->call('updateTableColumnState', 'syllabus_completed', (string) $this->subject->id, true);
    expect($this->subject->fresh()->syllabus_completed)->toBeTrue();

    Livewire::test(Attendance::class)
        ->set('selectedDate', '2026-12-14')
        ->assertSee('Syllabus complete (marking disabled)')
        ->call('toggleAttendance', $this->slot->id, 'present');
    expect(fn () => $attendance->set($this->user, $this->slot->id, $this->semester->id, '2026-12-14', AttendanceStatus::Present))
        ->toThrow(ValidationException::class, 'syllabus is complete');
    expect(fn () => $attendance->toggle($this->user, $this->slot->id, $this->semester->id, '2026-12-07', AttendanceStatus::Present))
        ->toThrow(ValidationException::class, 'syllabus is complete');
    expect($this->slot->attendanceRecords()->count())->toBe(1)
        ->and($mark->fresh()->status)->toBe(AttendanceStatus::Present);

    $subjects->call('updateTableColumnState', 'syllabus_completed', (string) $this->subject->id, false);
    expect($this->subject->fresh()->syllabus_completed)->toBeFalse();
    expect($attendance->set($this->user, $this->slot->id, $this->semester->id, '2026-12-14', AttendanceStatus::Absent)->status)
        ->toBe(AttendanceStatus::Absent);
});

it('does not let someone complete the syllabus of another user through the inline column', function (): void {
    $this->actingAs(User::factory()->create())->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    Livewire::test(ListSubjects::class)
        ->assertCanNotSeeTableRecords([$this->subject])
        ->call('updateTableColumnState', 'syllabus_completed', (string) $this->subject->id, true);
    expect($this->subject->fresh()->syllabus_completed)->toBeFalse();
});

it('skips attendance reminders while the syllabus is complete', function (): void {
    Queue::fake();
    $this->user->telegramAccount()->create([
        'telegram_user_id' => '100', 'chat_id' => '100', 'linked_at' => now(), 'reminders_enabled' => true,
    ]);
    $reminders = app(DispatchDueTelegramReminders::class);
    $time = CarbonImmutable::parse('2026-12-14 08:45', config('app.timezone'));

    expect($reminders->dispatchDueAt($time, dryRun: true))->toHaveCount(1);
    $this->subject->forceFill(['syllabus_completed' => true])->save();
    expect($reminders->dispatchDueAt($time, dryRun: true))->toBe([]);
    Queue::assertNothingPushed();
});
