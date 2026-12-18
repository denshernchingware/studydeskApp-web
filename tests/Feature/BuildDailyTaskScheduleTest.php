<?php

use App\Actions\Telegram\BuildDailyTaskSchedule;
use App\Enums\AttendanceStatus;
use App\Enums\StudyTaskPriority;
use App\Models\AttendanceRecord;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use App\Models\StudyTask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->originalTimezone = date_default_timezone_get();
    config(['app.timezone' => 'Asia/Kolkata']);
    date_default_timezone_set('Asia/Kolkata');
});

afterEach(function (): void {
    date_default_timezone_set($this->originalTimezone);
});

it('reports only the owner’s unfinished tasks due today or overdue in priority and due-time order', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $task = fn (string $title, string $due, StudyTaskPriority $priority, array $details = []): StudyTask => StudyTask::factory()->for($owner)->create($details + [
        'title' => $title, 'due_at' => CarbonImmutable::parse($due), 'priority' => $priority,
    ]);

    $task("First task\r\n\ttitle\u{202E}", '2026-12-17 00:00', StudyTaskPriority::ImportantUrgent);
    $task('Later urgent task', '2026-12-17 17:00', StudyTaskPriority::ImportantUrgent);
    $task('Same time urgent task', '2026-12-17 17:00', StudyTaskPriority::ImportantUrgent);
    $task('Earlier but routine', '2026-12-17 09:00', StudyTaskPriority::NotImportantNotUrgent);
    $task('Most urgent overdue', '2026-12-16 13:00', StudyTaskPriority::ImportantUrgent);
    $task('Older routine overdue', '2026-12-14 13:00', StudyTaskPriority::NotImportantNotUrgent);
    $task('Future private task', '2026-12-18 00:00', StudyTaskPriority::ImportantUrgent);
    $task('Complete private task', '2026-12-17 11:00', StudyTaskPriority::ImportantUrgent, ['completed_at' => now()]);
    StudyTask::factory()->for($other)->create([
        'title' => 'Another user’s private task', 'due_at' => CarbonImmutable::parse('2026-12-17 06:00'),
    ]);

    $message = app(BuildDailyTaskSchedule::class)->build($owner, CarbonImmutable::parse('2026-12-16 19:00 UTC'));

    expect($message)->toContain('Schedule for today', 'Thu 17 Dec 2026', 'Tasks to do today:', 'Overdue tasks:',
        '00:00: First task title', '16 Dec, 13:00: Most urgent overdue')
        ->not->toContain('Future private task', 'Complete private task', 'Another user', "\u{202E}", "\r", "\t");
    $order = ['First task title', 'Later urgent task', 'Same time urgent task', 'Earlier but routine', 'Most urgent overdue', 'Older routine overdue'];
    $offsets = array_map(fn ($title) => strpos($message, $title), $order);
    $sorted = $offsets;
    sort($sorted);
    expect(in_array(false, $offsets, true))->toBeFalse()->and($offsets)->toBe($sorted);
});

it('reports overdue tasks each day until they are marked done', function (): void {
    $owner = User::factory()->create();
    $task = StudyTask::factory()->for($owner)->create([
        'title' => 'Submit practice work',
        'due_at' => CarbonImmutable::parse('2026-12-17 18:00'),
    ]);
    $formatter = app(BuildDailyTaskSchedule::class);
    foreach (['2026-12-18 08:00', '2026-12-19 08:00'] as $date) {
        expect($formatter->build($owner, CarbonImmutable::parse($date)))->toContain('Overdue tasks:', 'Submit practice work');
    }
    $task->update(['completed_at' => CarbonImmutable::parse('2026-12-19 18:00')]);

    expect($formatter->build($owner, CarbonImmutable::parse('2026-12-20 08:00')))
        ->toContain("Tasks to do today:\nNone.\n\nOverdue tasks:\nNone.")
        ->not->toContain('Submit practice work');
});

it('includes owner scheduled videos and timetable subjects, and lists marked absences with times', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $semester = Semester::factory()->for($owner)->create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
    $owner->forceFill(['active_semester_id' => $semester->id])->save();
    $subject = fn (string $name) => Subject::factory()->for($owner)->for($semester)->create(['name' => $name]);
    $slot = fn (Subject $subject, int $weekday, string $start) => TimetableSlot::factory()->for($subject)->create([
        'weekday' => $weekday, 'start_time' => $start.':00:00', 'end_time' => ((int) $start + 1).':00:00',
        'effective_from' => '2026-12-01',
    ]);

    $slot($subject('Business Statistics'), 5, '10');
    $absentToday = $slot($subject('Accounting lecture'), 5, '09');
    $absentPast = $slot($subject('Managerial Economics'), 4, '13');
    $presentPast = $slot($subject('Already attended'), 4, '16');
    foreach ([[$absentToday, '2026-12-18', AttendanceStatus::Absent], [$absentPast, '2026-12-17', AttendanceStatus::Absent],
        [$presentPast, '2026-12-17', AttendanceStatus::Present]] as [$class, $date, $status]) {
        AttendanceRecord::factory()->for($class)->create(['session_date' => $date, 'status' => $status, 'absence_reason' => 'Private reason']);
    }
    $otherSemester = Semester::factory()->for($other)->create(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-31']);
    $otherSubject = Subject::factory()->for($other)->for($otherSemester)->create(['name' => 'Private other subject']);
    $slot($otherSubject, 5, '11');

    $video = function (string $title, string $start, string $end, ?string $completed = null, ?User $user = null) use ($owner): void {
        $user ??= $owner;
        $video = YoutubeVideo::create([
            'user_id' => $user->id, 'youtube_video_id' => substr(hash('sha256', $title), 0, 11),
            'title' => $title, 'duration_seconds' => 1200,
        ]);
        YoutubeStudyBlock::create([
            'user_id' => $user->id, 'youtube_video_id' => $video->id, 'start_second' => 0, 'end_second' => 900,
            'starts_at' => $start, 'ends_at' => $end, 'completed_at' => $completed,
        ]);
    };
    $video('Probability walkthrough', '2026-12-18 14:00', '2026-12-18 14:15');
    $video('Old revision video', '2026-12-16 18:00', '2026-12-16 18:15');
    $video('Future video', '2026-12-19 15:00', '2026-12-19 15:15');
    $video('Completed video', '2026-12-18 16:00', '2026-12-18 16:15', '2026-12-18 16:15');
    $video('Private other video', '2026-12-18 17:00', '2026-12-18 17:15', user: $other);

    $message = app(BuildDailyTaskSchedule::class)->build($owner, CarbonImmutable::parse('2026-12-18 18:00'));
    expect($message)->toContain("Videos to watch today:\n1. 14:00–14:15: Probability walkthrough",
        "Overdue videos:\n1. 16 Dec, 18:00–18:15: Old revision video",
        "Subjects to study:\n1. 10:00–11:00: Business Statistics",
        "Overdue subjects (marked absent):\n1. 18 Dec, 09:00–10:00: Accounting lecture",
        '2. 17 Dec, 13:00–14:00: Managerial Economics')
        ->not->toContain('Future video', 'Completed video', 'Private other video', 'Private other subject', 'Already attended', 'Private reason');
    expect(substr_count($message, 'Accounting lecture'))->toBe(1);
});

it('fits a high-volume unicode digest into one message and says how many tasks were omitted', function (): void {
    $owner = User::factory()->create();
    $title = str_repeat('🚀', 100);
    StudyTask::factory()->for($owner)->count(70)->create(['title' => $title, 'due_at' => CarbonImmutable::parse('2026-12-17 17:00')]);
    StudyTask::factory()->for($owner)->count(40)->create(['title' => $title, 'due_at' => CarbonImmutable::parse('2026-12-16 17:00')]);

    $message = app(BuildDailyTaskSchedule::class)->build($owner, CarbonImmutable::parse('2026-12-17 08:00'));
    [$heading, $due, $overdue] = explode("\n\n", $message);

    expect(intdiv(strlen(mb_convert_encoding($message, 'UTF-16LE', 'UTF-8')), 2))->toBeLessThan(4096)
        ->and(mb_check_encoding($message, 'UTF-8'))->toBeTrue()
        ->and($heading)->toContain('Schedule for today')
        ->and($due)->toContain('Tasks to do today:', '+ '.(70 - preg_match_all('/^\d+\./m', $due)).' more not shown')
        ->and($overdue)->toContain('Overdue tasks:', '+ '.(40 - preg_match_all('/^\d+\./m', $overdue)).' more not shown');
});
