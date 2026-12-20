<?php

use App\Actions\BuildStudyReplan;
use App\Actions\Telegram\BuildDailyTaskSchedule;
use App\Enums\AttendanceStatus;
use App\Enums\StudyTaskPriority;
use App\Filament\Pages\StudyReplan;
use App\Models\AttendanceRecord;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', config('app.timezone')));
    $this->student = User::factory()->create();
    $this->student->forceFill(['study_start_date' => '2026-12-07'])->save();
    $this->semester = Semester::factory()->for($this->student)->create(['starts_on' => '2026-12-07', 'ends_on' => '2026-12-31']);
    $this->student->forceFill(['active_semester_id' => $this->semester->id])->save();
    $this->subject = Subject::factory()->for($this->student)->for($this->semester)->create(['name' => 'Economics', 'exam_on' => '2026-12-16']);
    $this->slot = TimetableSlot::factory()->for($this->subject)->create(['weekday' => 1, 'effective_from' => '2026-12-07']);
    AttendanceRecord::factory()->for($this->slot)->create(['session_date' => '2026-12-07', 'status' => AttendanceStatus::Present]);
    $this->absence = AttendanceRecord::factory()->for($this->slot)->create(['session_date' => '2026-12-14', 'status' => AttendanceStatus::Absent]);
    $this->settings = ['deadline' => '2026-12-28', 'from' => '18:00', 'to' => '20:00', 'dailyMinutes' => 15, 'lessonMinutes' => 30, 'blockMinutes' => 15, 'target' => 75];

    $this->actingAs($this->student)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
});

it('suggests split sessions before the exam and calculates the attendance target separately', function (): void {
    TimetableSlot::factory()->for($this->subject)->create([
        'weekday' => 1, 'effective_from' => '2026-12-14', 'effective_until' => '2026-12-14',
        'start_time' => '18:00:00', 'end_time' => '18:15:00',
    ]);

    $video = YoutubeVideo::create(['user_id' => $this->student->id, 'youtube_video_id' => 'ABC12345678', 'title' => 'Reserved video', 'duration_seconds' => 1800]);
    YoutubeStudyBlock::create([
        'user_id' => $this->student->id, 'youtube_video_id' => $video->id, 'start_second' => 0, 'end_second' => 1800,
        'starts_at' => '2026-12-15 18:00:00', 'ends_at' => '2026-12-15 18:30:00',
    ]);

    $plan = app(BuildStudyReplan::class)->preview($this->student, $this->semester, $this->settings);
    expect($plan['shortfall'])->toBe(0)
        ->and(array_column($plan['rows'], 'starts'))->toBe(['2026-12-14T18:15', '2026-12-15T18:30'])
        ->and(array_column($plan['rows'], 'minutes'))->toBe([15, 15])
        ->and($plan['attendance'][0])->toMatchArray(['present' => 1, 'expected' => 2, 'future' => 3, 'required' => 3, 'reachable' => true]);
    $this->assertDatabaseCount('study_tasks', 0);
});

it('shows shortfall and an unreachable target instead of booking after a deadline', function (): void {
    $settings = [...$this->settings, 'deadline' => '2026-12-14', 'target' => 90];
    $plan = app(BuildStudyReplan::class)->preview($this->student, $this->semester, $settings);
    expect($plan['shortfall'])->toBe(15)
        ->and($plan['rows'])->toHaveCount(1)
        ->and($plan['attendance'][0])->toMatchArray(['present' => 1, 'expected' => 2, 'future' => 0, 'required' => 1, 'reachable' => false, 'max' => 50]);
});

it('blocks an overlapping edit, approves corrected dates, and shows the blocks on Calendar and Telegram', function (): void {
    $this->get('/admin/replan')->assertOk()->assertSee('Generate preview');
    $page = Livewire::test(StudyReplan::class)->set('settings', $this->settings)->call('generate')
        ->assertHasNoErrors()->assertSee('Catch-up plan')->assertSee('Attend at least 2 of the 2 upcoming classes.');
    $this->assertDatabaseCount('study_tasks', 0);

    $page->set('starts.1', '2026-12-14T18:05')->call('approve')->assertHasErrors('starts.1');
    $this->assertDatabaseCount('study_tasks', 0);

    $page->set('starts.1', '2026-12-15T19:00')->call('approve')->assertHasNoErrors()->assertNotified('Saved 2 catch-up blocks');
    $this->assertDatabaseCount('study_tasks', 2);
    $this->assertDatabaseCount('attendance_records', 2);
    $this->assertDatabaseCount('timetable_slots', 1);
    $this->get('/admin/calendar?day=2026-12-15')->assertOk()->assertSee('Catch up: Economics')->assertSee('19:00–19:15');
    $digest = app(BuildDailyTaskSchedule::class)->build($this->student, CarbonImmutable::parse('2026-12-15 08:00', config('app.timezone')));
    expect($digest)->toContain('19:00–19:15: Catch up: Economics');
});

it('replaces only unfinished catch-up blocks and retains completed work and ordinary tasks', function (): void {
    $replan = app(BuildStudyReplan::class);
    $preview = $replan->preview($this->student, $this->semester, $this->settings);
    $replan->approve($this->student, $this->semester, $this->settings, $preview['rows'], array_column($preview['rows'], 'starts'));
    $done = $this->student->studyTasks()->oldest('due_at')->firstOrFail();
    $done->update(['completed_at' => now()]);
    $ordinary = $this->student->studyTasks()->create(['title' => 'Read textbook', 'due_at' => now()->addDay(), 'priority' => StudyTaskPriority::ImportantNotUrgent]);

    $preview = $replan->preview($this->student, $this->semester, $this->settings);
    expect($preview['rows'])->toHaveCount(1);
    $replan->approve($this->student, $this->semester, $this->settings, $preview['rows'], ['2026-12-15T19:30']);

    $this->assertDatabaseCount('study_tasks', 3);
    expect($done->fresh()->completed_at)->not->toBeNull()
        ->and($ordinary->fresh()->title)->toBe('Read textbook');
    $this->assertDatabaseHas('study_tasks', ['due_at' => '2026-12-15 19:30:00', 'catch_up_minutes' => 15, 'catch_up_attendance_id' => $this->absence->id]);
});

it('rejects another student’s semester', function (): void {
    $other = User::factory()->create();
    $semester = Semester::factory()->for($other)->create();
    Livewire::test(StudyReplan::class)->set('semesterId', $semester->id)->call('generate')->assertHasErrors('semesterId');
    $this->assertDatabaseCount('study_tasks', 0);
});
