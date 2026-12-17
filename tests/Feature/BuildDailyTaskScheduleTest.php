<?php

use App\Actions\Telegram\BuildDailyTaskSchedule;
use App\Enums\StudyTaskPriority;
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

    expect($message)->toContain('Schedule for today', 'Thu 17 Dec 2026', 'Due today (4)', 'Overdue (2)',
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
        expect($formatter->build($owner, CarbonImmutable::parse($date)))->toContain('Overdue (1)', 'Submit practice work');
    }
    $task->update(['completed_at' => CarbonImmutable::parse('2026-12-19 18:00')]);

    expect($formatter->build($owner, CarbonImmutable::parse('2026-12-20 08:00')))
        ->toContain('No unfinished tasks due today or overdue.')
        ->not->toContain('Submit practice work');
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
        ->and($due)->toContain('Due today (70)', '+ '.(70 - substr_count($due, '•')).' more tasks not shown')
        ->and($overdue)->toContain('Overdue (40)', '+ '.(40 - substr_count($overdue, '•')).' more tasks not shown');
});
