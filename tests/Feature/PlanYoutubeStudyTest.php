<?php

use App\Actions\PlanYoutubeStudy;
use App\Models\User;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('splits a two hour video, protects reservations, and resumes after a missed block', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 08:00:00', config('app.timezone')));
    $user = User::factory()->create();
    $video = YoutubeVideo::query()->forceCreate([
        'user_id' => $user->id, 'youtube_video_id' => 'AbCdEfG1234',
        'duration_seconds' => 7200, 'title' => 'Cost accounting',
    ]);
    $planner = app(PlanYoutubeStudy::class);
    $time = CarbonImmutable::parse('2026-12-17 20:00:00', config('app.timezone'));
    $proposed = $planner->suggest($user, $video, $time, 15, 8);
    expect($proposed)->toHaveCount(8)->and($proposed[7]['end_second'])->toBe(7200);
    $blocks = $planner->reserve($user, $video, $proposed);

    $other = YoutubeVideo::query()->forceCreate([
        'user_id' => $user->id, 'youtube_video_id' => 'AbCdEfG1235',
        'duration_seconds' => 900, 'title' => 'Budget analysis',
    ]);
    expect(fn () => $planner->reserve($user, $other, [$proposed[0]]))->toThrow(ValidationException::class);

    $this->travelTo($time->addDay()->addMinutes(2));
    expect($planner->resumeSecond($blocks[1]))->toBe(0);
    $planner->complete($user, $blocks[1]);
    expect($planner->resumeSecond($blocks[2]))->toBe(900);
});


it('ranks relevant videos using exam, quiz and missed classes and avoids the actual timetable', function () {
    $today = CarbonImmutable::parse('2026-12-17 08:00:00', config('app.timezone'));
    $this->travelTo($today);
    $user = User::factory()->create();
    $semester = \App\Models\Semester::factory()->create(['user_id' => $user->id]);
    $subject = \App\Models\Subject::factory()->create([
        'user_id' => $user->id, 'semester_id' => $semester->id, 'name' => 'Economics', 'exam_on' => today()->addDays(2),
    ]);
    $slot = \App\Models\TimetableSlot::factory()->create([
        'subject_id' => $subject->id, 'weekday' => $today->dayOfWeek,
        'start_time' => '09:00:00', 'end_time' => '10:00:00',
    ]);
    \App\Models\QuizAttempt::query()->forceCreate([
        'user_id' => $user->id, 'subject_id' => $subject->id, 'level' => 'easy',
        'submitted_at' => now(), 'score' => 0, 'questions' => [['prompt' => 'Example']],
    ]);
    \App\Models\AttendanceRecord::query()->create([
        'user_id' => $user->id, 'timetable_slot_id' => $slot->id,
        'session_date' => today()->subWeek(), 'status' => \App\Enums\AttendanceStatus::Absent,
    ]);
    $untagged = YoutubeVideo::query()->forceCreate([
        'user_id' => $user->id, 'youtube_video_id' => 'AbCdEfG1234', 'duration_seconds' => 900, 'title' => 'Other video',
    ]);
    $video = YoutubeVideo::query()->forceCreate([
        'user_id' => $user->id, 'subject_id' => $subject->id,
        'youtube_video_id' => 'AbCdEfG1235', 'duration_seconds' => 900, 'title' => 'Economics revision',
    ]);
    $planner = app(PlanYoutubeStudy::class);
    $ranked = $planner->rank($user);
    expect($ranked[0]['video']->is($video))->toBeTrue()
        ->and($ranked[0]['reason'])->toContain('exam in 2', 'missed question', 'missed class')
        ->and($ranked[1]['video']->is($untagged))->toBeTrue();
    $suggested = $planner->suggest($user, $video, $today->setHour(9), 15, 2);
    expect($suggested)->toHaveCount(1)->and($suggested[0]['starts_at']->format('Y-m-d H:i'))->toBe('2026-12-18 09:00');
});
