<?php

use App\Actions\AttendanceStatistics;
use App\Actions\SaveAttendanceRecord;
use App\Actions\Telegram\BuildWeeklyTelegramSummary;
use App\Ai\Tools\GetAttendanceProgress;
use App\Ai\Tools\RecommendSubjectPriorities;
use App\Enums\AttendanceStatus;
use App\Filament\Pages\Attendance;
use App\Filament\Resources\Subjects\Pages\CreateSubject;
use App\Filament\Widgets\DashboardWeeklyConsistency;
use App\Models\AttendanceRecord;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->timezone = config('app.timezone');
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', $this->timezone));
    $this->attendanceOwner = User::factory()->create(['study_start_date' => '2026-12-08']);
    $this->attendanceSemester = Semester::factory()->for($this->attendanceOwner)->create([
        'starts_on' => '2026-12-07',
        'ends_on' => '2027-01-05',
    ]);
    $this->attendanceOwner->forceFill(['active_semester_id' => $this->attendanceSemester->id])->save();
    $this->attendanceSubject = Subject::factory()->for($this->attendanceOwner)->for($this->attendanceSemester)->create([
        'name' => 'Marketing',
        'required_sessions' => 1,
    ]);
    $this->attendanceSlots = function (array $attributes = []): TimetableSlot {
        return TimetableSlot::factory()->for($this->attendanceSubject)->create($attributes + [
            'user_id' => $this->attendanceOwner->id, 'weekday' => 1, 'start_time' => '09:00',
            'end_time' => '10:00', 'effective_from' => '2026-12-07', 'effective_until' => null,
        ]);
    };
});

it('counts only started timetable occurrences and distinguishes absence from missing marks', function (): void {
    $recurring = ($this->attendanceSlots)();
    // One past session and two future sessions: only the past one counts.
    ($this->attendanceSlots)(['weekday' => 2, 'effective_from' => '2026-12-15', 'effective_until' => '2026-12-15']);
    ($this->attendanceSlots)(['weekday' => 3, 'effective_from' => '2026-12-23', 'start_time' => '11:00', 'end_time' => '12:00']);
    ($this->attendanceSlots)(['weekday' => 4, 'effective_from' => '2026-12-24']);

    $records = app(SaveAttendanceRecord::class);
    $records->set($this->attendanceOwner, $recurring->id, $this->attendanceSemester->id, '2026-12-14', AttendanceStatus::Present);
    $records->set($this->attendanceOwner, $recurring->id, $this->attendanceSemester->id, '2026-12-21', AttendanceStatus::Absent);

    $stats = app(AttendanceStatistics::class);
    $row = $stats->forSemester($this->attendanceOwner, $this->attendanceSemester)[0];
    expect($row['expected_sessions'])->toBe(3)
        ->and($row['present'])->toBe(1)->and($row['absent'])->toBe(1)
        ->and($row['unmarked_sessions'])->toBe(1)->and(round($row['rate'], 1))->toBe(33.3)
        ->and($stats->totalsForSemester($this->attendanceOwner, $this->attendanceSemester)['unmarked'])->toBe(1);

    $tool = new GetAttendanceProgress($this->attendanceOwner, $this->attendanceSemester, $stats);
    $data = json_decode((string) $tool->handle(new Request), true, flags: JSON_THROW_ON_ERROR);
    expect($data['subjects'][0]['attendance_rate_percent'])->toBe(33.3)
        ->and($data['subjects'][0])->not->toHaveKey('target_required');
    $priorities = new RecommendSubjectPriorities($this->attendanceOwner, $this->attendanceSemester, $stats);
    $data = json_decode((string) $priorities->handle(new Request), true, flags: JSON_THROW_ON_ERROR);
    expect($data['priorities'][0]['recent_expected'])->toBe(1)
        ->and($data['priorities'][0]['recent_attendance_rate_percent'])->toBe(0)
        ->and($data['priorities'][0]['next_session'])->toBe('2026-12-23 11:00:00');

    $telegram = app(BuildWeeklyTelegramSummary::class)->build($this->attendanceOwner, $this->attendanceSemester,
        CarbonImmutable::parse('2026-12-14', $this->timezone));
    expect($telegram['rate'])->toBe(50.0)->and($telegram['unmarked'])->toBe(1)
        ->and($telegram['message'])->toContain('Attendance (Present / Expected): 50.0%');
});

it('no longer prevents attendance when a legacy required-session value is reached', function (): void {
    $slot = ($this->attendanceSlots)();
    $records = app(SaveAttendanceRecord::class);
    foreach (['2026-12-14', '2026-12-21'] as $date) {
        $records->set($this->attendanceOwner, $slot->id, $this->attendanceSemester->id, $date, AttendanceStatus::Present);
    }
    $row = app(AttendanceStatistics::class)->forSemester($this->attendanceOwner, $this->attendanceSemester)[0];
    expect($row['present'])->toBe(2)->and($row['expected_sessions'])->toBe(2)->and((float) $row['rate'])->toBe(100.0);

    $this->actingAs($this->attendanceOwner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(Attendance::class)->assertSee('Unmarked')->assertSee('100.0%')
        ->assertDontSee('Present target reached')->assertDontSee('Target progress');
});

it('creates a subject without an attendance target and shows no rate until a session starts', function (): void {
    $this->actingAs($this->attendanceOwner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(CreateSubject::class)->assertDontSee('Required sessions')
        ->fillForm(['name' => 'Demand analysis', 'color' => 'blue'])->call('create')->assertHasNoFormErrors();
    $subject = $this->attendanceOwner->subjects()->where('name', 'Demand analysis')->sole();
    expect($subject->required_sessions)->toBe(0);
    $row = collect(app(AttendanceStatistics::class)->forSemester($this->attendanceOwner, $this->attendanceSemester))
        ->first(fn ($row) => $row['subject']->is($subject));
    expect($row['expected_sessions'])->toBe(0)->and($row['rate'])->toBeNull();
});

it('requires an absence reason in the web modal and shows the saved reason', function (): void {
    $slot = ($this->attendanceSlots)();
    $this->actingAs($this->attendanceOwner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $page = Livewire::test(Attendance::class)->set('selectedDate', '2026-12-21')
        ->call('toggleAttendance', $slot->id, 'absent', true)
        ->call('toggleAttendance', $slot->id, 'absent')
        ->assertActionMounted('markAbsent')->assertDispatched('sync-action-modals');
    expect(AttendanceRecord::count())->toBe(0);

    $page->callMountedAction()->assertHasFormErrors(['absence_reason' => 'required']);
    expect(AttendanceRecord::count())->toBe(0);

    $page->set('selectedDate', '2026-12-14')
        ->fillForm(['absence_reason' => '  Family commitment  '])->callMountedAction()->assertHasNoFormErrors()
        ->assertSee('Family commitment')
        ->set('selectedDate', '2026-12-21')->assertSee('Clear Absent');
    $record = AttendanceRecord::sole();
    expect($record->status)->toBe(AttendanceStatus::Absent)
        ->and($record->session_date->toDateString())->toBe('2026-12-21')
        ->and($record->absence_reason)->toBe('Family commitment');

    $page->call('toggleAttendance', $slot->id, 'present');
    expect($record->fresh()->status)->toBe(AttendanceStatus::Present)
        ->and($record->fresh()->absence_reason)->toBeNull();
});

it('keeps the Telegram attendance save path nullable without wiping a reason already saved on the web', function (): void {
    $slot = ($this->attendanceSlots)();
    $attendance = app(SaveAttendanceRecord::class);
    $args = [$this->attendanceOwner, $slot->id, $this->attendanceSemester->id, '2026-12-21', AttendanceStatus::Absent];
    $record = $attendance->set(...$args);
    expect($record->absence_reason)->toBeNull();

    $attendance->set(...[...$args, 'Family commitment']);
    expect($attendance->set(...$args)->absence_reason)->toBe('Family commitment');
});

it('updates the attendance overview and both charts from one range filter', function (): void {
    $monday = ($this->attendanceSlots)();
    $secondMonday = ($this->attendanceSlots)([
        'start_time' => '10:00', 'end_time' => '11:00',
        'effective_from' => '2026-12-21', 'effective_until' => '2026-12-21',
    ]);
    ($this->attendanceSlots)([
        'start_time' => '11:00', 'end_time' => '12:00',
        'effective_from' => '2026-12-21', 'effective_until' => '2026-12-21',
    ]);
    $tuesday = ($this->attendanceSlots)([
        'weekday' => 2, 'effective_from' => '2026-12-22', 'effective_until' => '2026-12-22',
    ]);
    ($this->attendanceSlots)([
        'weekday' => 3, 'start_time' => '11:00', 'end_time' => '12:00',
        'effective_from' => '2026-12-23',
    ]);

    $records = app(SaveAttendanceRecord::class);
    $records->set($this->attendanceOwner, $monday->id, $this->attendanceSemester->id, '2026-12-14', AttendanceStatus::Present);
    $records->set($this->attendanceOwner, $monday->id, $this->attendanceSemester->id, '2026-12-21', AttendanceStatus::Present);
    $records->set($this->attendanceOwner, $secondMonday->id, $this->attendanceSemester->id, '2026-12-21', AttendanceStatus::Present);
    $records->set($this->attendanceOwner, $tuesday->id, $this->attendanceSemester->id, '2026-12-22', AttendanceStatus::Absent);

    $this->actingAs($this->attendanceOwner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());


    $widget = Livewire::withoutLazyLoading()->test(DashboardWeeklyConsistency::class)
        ->assertSee('Daily attendance')
        ->assertSee('Attendance trend')
        ->assertSee('Attendance this week')
        ->assertSee('2 of 4 expected classes')
        ->assertSee('Mon 21 Dec: 2 present, 0 absent, 1 unmarked');

    $overview = new ReflectionMethod(DashboardWeeklyConsistency::class, 'getViewData');
    $weekly = $overview->invoke($widget->instance())['overview'];
    expect($weekly['daily'])->toHaveCount(7)
        ->and($weekly['totals'])->toBe(['expected' => 4, 'present' => 2, 'absent' => 1, 'unmarked' => 1, 'rate' => 50.0])
        ->and(array_column($weekly['trend'], 'rate'))->toBe([null, null, 100.0, 50.0])
        ->and($weekly['daily'][6]['expected'])->toBe(0);

    $widget->set('filter', 'monthly')
        ->assertSee('Attendance this month')
        ->assertSee('3 of 5 expected classes')
        ->assertSee('Weekly rates within the selected month.');

    $monthly = $overview->invoke($widget->instance())['overview'];
    expect($monthly['daily'])->toHaveCount(23)
        ->and($monthly['totals']['rate'])->toBe(60.0)
        ->and(array_column($monthly['trend'], 'rate'))->toBe([null, null, 100.0, 50.0]);
});
