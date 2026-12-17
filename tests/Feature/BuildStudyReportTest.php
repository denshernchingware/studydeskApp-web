<?php

use App\Actions\BuildStudyReport;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function reportDate(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, config('app.timezone'));
}

function reportSubject(User $user, array $attributes = []): Subject
{
    $semester = Semester::factory()->for($user)->create(['starts_on' => '2026-10-01', 'ends_on' => '2027-01-31']);
    $user->forceFill(['active_semester_id' => $semester->id])->save();

    return Subject::factory()->for($user)->for($semester)->create($attributes + ['name' => 'Statistics']);
}

function reportQuiz(User $owner, Subject $subject, string $submittedAt, int $answer = 1): void
{
    QuizAttempt::create([
        'user_id' => $owner->id,
        'subject_id' => $subject->id,
        'level' => 'easy',
        'questions' => [
            ['topic_id' => -40, 'topic_title' => 'Probability notes.pdf', 'correct_index' => 0],
            ['topic_id' => 10, 'topic_title' => 'Distributions', 'correct_index' => 1],
        ],
    ])->forceFill(['answers' => [$answer, 1], 'score' => $answer === 1 ? 1 : 2, 'submitted_at' => reportDate($submittedAt)])->save();
}

it('aggregates the exact calendar month, distinguishes missing marks, and scopes status and quiz data', function (): void {
    Http::preventStrayRequests();
    $this->travelTo(reportDate('2026-12-01 18:00:00'));
    $owner = User::factory()->create(['study_start_date' => '2026-10-01']);
    $subject = reportSubject($owner, ['exam_on' => '2026-12-24']);
    $other = User::factory()->create(['study_start_date' => '2026-10-01']);
    $foreignSubject = reportSubject($other, ['name' => 'Private outside subject']);
    $slot = TimetableSlot::factory()->for($subject)->create(['weekday' => 1, 'effective_from' => '2026-10-01']);
    $tuesday = TimetableSlot::factory()->for($subject)->create([
        'weekday' => 2, 'effective_from' => '2026-11-10', 'effective_until' => '2026-11-10',
    ]);
    TimetableSlot::factory()->for($foreignSubject)->create(['weekday' => 1, 'effective_from' => '2026-10-01']);
    foreach ([[$slot, '2026-11-02', AttendanceStatus::Present], [$slot, '2026-11-09', AttendanceStatus::Present],
        [$slot, '2026-11-16', AttendanceStatus::Absent], [$tuesday, '2026-11-10', AttendanceStatus::Present],
        [$slot, '2026-10-26', AttendanceStatus::Present]] as [$session, $date, $mark]) {
        AttendanceRecord::create([
            'user_id' => $owner->id, 'timetable_slot_id' => $session->id, 'session_date' => $date, 'status' => $mark,
        ]);
    }
    $unit = $subject->syllabusUnits()->create(['title' => 'Probability', 'name_key' => 'probability']);
    $unit->topics()->create(['title' => 'Past', 'name_key' => 'past', 'completed_at' => reportDate('2026-10-31 23:59:59')]);
    $unit->topics()->create(['title' => 'Late November', 'name_key' => 'late-november', 'completed_at' => reportDate('2026-11-30 23:59:59')]);
    $unit->topics()->create(['title' => 'New month', 'name_key' => 'new-month', 'completed_at' => reportDate('2026-12-01 10:00:00')]);
    $unit->topics()->create(['title' => 'Future', 'name_key' => 'future', 'completed_at' => reportDate('2026-12-02 10:00:00')]);

    reportQuiz($owner, $subject, '2026-11-01 00:00:00');
    reportQuiz($owner, $subject, '2026-11-30 23:59:59', 0);
    reportQuiz($owner, $subject, '2026-12-01 00:00:00');
    reportQuiz($other, $foreignSubject, '2026-11-20 18:00:00');
    reportQuiz($owner, $foreignSubject, '2026-11-20 18:00:00');

    $result = app(BuildStudyReport::class)->build($owner, reportDate('2026-11-01'), reportDate('2026-11-30'), reportDate('2026-12-01 18:00:00'));

    expect($result['attendance'])->toMatchArray(['expected' => 6, 'present' => 3, 'absent' => 1, 'unmarked' => 2, 'percentage' => 50.0])
        ->and(array_column($result['attendance']['subjects'], 'name'))->toBe(['Statistics'])
        ->and($result['syllabus'])->toMatchArray(['topics' => 4, 'completed' => 3, 'completed_in_period' => 1])
        ->and($result['syllabus']['subjects'][0]['revision_target'])->toBe('2026-12-10')
        ->and($result['quizzes'])->toMatchArray(['attempts' => 2, 'questions' => 4, 'correct' => 3])
        ->and($result['quizzes']['weak_spots'])->toBe([['subject' => 'Statistics', 'topic' => 'Probability notes.pdf', 'source' => 'Library', 'missed' => 1]])
        ->and($result['message'])->toContain('3/6 present (50.0%)', 'Active semester:', '1 topic left', 'Revision target: 10 Dec')->not->toContain('Private outside subject');
    Http::assertNothingSent();
});

it('stops observations at publication and recommends the owner’s actual upcoming block', function (): void {
    $this->travelTo(reportDate('2026-12-20 20:00:00'));
    $owner = User::factory()->create(['study_start_date' => '2026-12-01']);
    $subject = reportSubject($owner);
    TimetableSlot::factory()->for($subject)->create([
        'weekday' => 0, 'start_time' => '10:00', 'end_time' => '11:00',
        'effective_from' => '2026-12-20', 'effective_until' => '2026-12-20',
    ]);
    TimetableSlot::factory()->for($subject)->create([
        'weekday' => 0, 'start_time' => '18:00', 'end_time' => '19:00',
        'effective_from' => '2026-12-20', 'effective_until' => '2026-12-20',
    ]);
    reportQuiz($owner, $subject, '2026-12-20 17:00:00');
    $video = YoutubeVideo::create([
        'user_id' => $owner->id, 'subject_id' => $subject->id, 'youtube_video_id' => 'dQw4w9WgXcQ',
        'title' => 'Probability practice', 'duration_seconds' => 900,
    ]);
    YoutubeStudyBlock::create([
        'user_id' => $owner->id, 'youtube_video_id' => $video->id,
        'start_second' => 0, 'end_second' => 900, 'starts_at' => reportDate('2026-12-22 09:00'),
        'ends_at' => reportDate('2026-12-22 09:15'),
    ]);

    $result = app(BuildStudyReport::class)->build($owner, reportDate('2026-12-14'), reportDate('2026-12-20'), reportDate('2026-12-20 16:00'));

    expect($result['attendance'])->toMatchArray(['expected' => 1, 'unmarked' => 1])
        ->and($result['quizzes'])->toMatchArray(['attempts' => 0, 'questions' => 0, 'correct' => 0])
        ->and($result['message'])->toContain('not tested in this period', 'Tue 22 Dec, 09:00', 'Probability practice', '1 unrecorded class')
        ->and($result['next_actions'])->toHaveCount(2);
});

it('does not imply low performance when a semester has no recorded study activity', function (): void {
    $owner = User::factory()->create(['study_start_date' => '2026-10-01']);
    reportSubject($owner);
    $result = app(BuildStudyReport::class)->build($owner, reportDate('2026-11-01'), reportDate('2026-11-30'), reportDate('2026-12-01 18:00:00'));

    expect($result['attendance']['percentage'])->toBeNull()
        ->and($result['quizzes']['weak_spots'])->toBe([])
        ->and($result['message'])->toContain('not tested in this period', 'no topics tracked yet');
});
