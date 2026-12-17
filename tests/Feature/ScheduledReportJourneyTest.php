<?php

use App\Actions\ManageSubjectSyllabus;
use App\Enums\TimetableMode;
use App\Models\AttendanceRecord;
use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\StudyReport;
use App\Models\StudyResource;
use App\Models\Subject;
use App\Models\TelegramAccount;
use App\Models\TelegramDelivery;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('publishes and displays actual weekly and monthly reports from the same study activity', function (): void {
    config(['app.timezone' => 'Asia/Kolkata', 'services.telegram.bot_token' => 'synthetic-test-token']);
    Http::preventStrayRequests();
    Http::fake([
        'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]]),
    ]);
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-01 08:00', 'Asia/Kolkata'));
    $user = User::factory()->create(['study_start_date' => '2026-11-01', 'timetable_mode' => TimetableMode::Repeating]);
    $semester = Semester::factory()->for($user)->create(['name' => 'MBA Semester 1 (test)', 'starts_on' => '2026-11-01', 'ends_on' => '2027-01-31']);
    $user->forceFill(['active_semester_id' => $semester->id])->save();
    TelegramAccount::create([
        'user_id' => $user->id, 'telegram_user_id' => '900001', 'chat_id' => '900001',
        'linked_at' => '2026-11-01 12:00:00', 'weekly_summary_enabled' => true,
        'monthly_summary_enabled' => true, 'weekly_summary_day' => 0, 'weekly_summary_time' => '18:00:00',
    ]);
    $statistics = Subject::factory()->for($user)->for($semester)->create(['name' => 'Business Statistics', 'exam_on' => '2026-12-18']);
    $economics = Subject::factory()->for($user)->for($semester)->create(['name' => 'Managerial Economics', 'exam_on' => '2027-01-05']);
    $statsSlot = TimetableSlot::factory()->for($statistics)->create(['weekday' => 1, 'effective_from' => '2026-11-01']);
    $econSlot = TimetableSlot::factory()->for($economics)->create(['weekday' => 3, 'effective_from' => '2026-11-01']);
    foreach ([
        [$statsSlot, '2026-11-02', 'present'], [$statsSlot, '2026-11-09', 'present'],
        [$statsSlot, '2026-11-16', 'present'], [$statsSlot, '2026-11-23', 'absent'], [$statsSlot, '2026-11-30', 'present'],
        [$econSlot, '2026-11-04', 'present'], [$econSlot, '2026-11-11', 'absent'], [$econSlot, '2026-11-25', 'present'],
    ] as [$slot, $day, $status]) {
        AttendanceRecord::create(['user_id' => $user->id, 'timetable_slot_id' => $slot->id, 'session_date' => $day, 'status' => $status]);
    }
    app(ManageSubjectSyllabus::class)->merge($user, $statistics, [['title' => 'Probability', 'topics' => ['Conditional probability', 'Expected value', 'Poisson distribution', 'Sampling']]]);
    app(ManageSubjectSyllabus::class)->merge($user, $economics, [['title' => 'Cost and demand', 'topics' => ['Opportunity cost', 'Break-even analysis', 'Demand forecasting']]]);
    foreach ([[$statistics, 'Expected value', '2026-11-10'], [$statistics, 'Poisson distribution', '2026-11-24'], [$economics, 'Opportunity cost', '2026-11-26']] as [$subject, $topic, $day]) {
        $subject->syllabusTopics()->where('syllabus_topics.title', $topic)->firstOrFail()->forceFill(['completed_at' => $day.' 14:00:00'])->save();
    }
    $document = StudyResource::create([
        'user_id' => $user->id, 'subject_id' => $statistics->id,
        'original_name' => 'Conditional Probability Notes.pdf', 'storage_path' => 'synthetic/test.pdf',
        'kind' => 'pdf', 'size_bytes' => 21, 'extracted_text' => 'Synthetic sample text', 'extraction_status' => 'ready',
    ]);
    $video = new YoutubeVideo;
    $video->forceFill([
        'user_id' => $user->id, 'subject_id' => $statistics->id,
        'youtube_video_id' => 'demo1234567', 'title' => 'Conditional probability practice', 'duration_seconds' => 1800,
    ])->save();
    (new YoutubeStudyBlock)->forceFill([
        'user_id' => $user->id, 'youtube_video_id' => $video->id,
        'starts_at' => CarbonImmutable::parse('2026-12-08 19:00', 'Asia/Kolkata'),
        'ends_at' => CarbonImmutable::parse('2026-12-08 19:15', 'Asia/Kolkata'),
        'start_second' => 0, 'end_second' => 900,
    ])->save();
    foreach ([[$statistics, 'Conditional probability', '2026-11-24', [true, false, false]], [$economics, 'Break-even analysis', '2026-11-10', [true, true, false]]] as [$subject, $topic, $day, $grades]) {
        $questions = collect($grades)->map(fn (bool $correct): array => [
            'type' => QuizAttempt::REASONING,
            'topic_id' => $subject->is($statistics) ? -$document->id : 100,
            'topic_title' => $subject->is($statistics) ? $document->original_name : $topic,
            'unit_title' => $subject->is($statistics) ? 'Library' : 'Syllabus', 'grade' => ['correct' => $correct],
        ])->all();
        QuizAttempt::create(['user_id' => $user->id, 'subject_id' => $subject->id, 'level' => 'recall', 'questions' => $questions])
            ->forceFill(['submitted_at' => $day.' 15:00:00', 'score' => count(array_filter($grades)), 'answers' => ['Sample one', 'Sample two', 'Sample three']])->save();
    }

    foreach (['2026-12-01 18:00', '2026-12-06 18:00'] as $scheduledAt) {
        $this->travelTo(CarbonImmutable::parse($scheduledAt, 'Asia/Kolkata'));
        $this->artisan('study:publish-reports')->assertSuccessful();
        $this->artisan('study:publish-reports')->assertSuccessful();
    }
    expect(StudyReport::query()->where('user_id', $user->id)->count())->toBe(2);

    foreach ([
        'weekly' => ['2026-11-23', '2026-11-29', 2, 1, 2, 1, 1, 2],
        'monthly' => ['2026-11-01', '2026-11-30', 9, 6, 3, 2, 3, 3],
    ] as $type => [$start, $end, $expected, $present, $wrong, $attempts, $correct, $completions]) {
        $report = StudyReport::query()->where('user_id', $user->id)->where('type', $type)->sole();
        expect($report->period_start->toDateString())->toBe($start)
            ->and($report->period_end->toDateString())->toBe($end);
        expect($report->payload['attendance']['expected'])->toBe($expected)
            ->and($report->payload['attendance']['present'])->toBe($present)
            ->and($report->payload['syllabus']['completed_in_period'])->toBe($completions)
            ->and($report->payload['quizzes']['attempts'])->toBe($attempts)
            ->and($report->payload['quizzes']['correct'])->toBe($correct)
            ->and($report->payload['quizzes']['questions'] - $correct)->toBe($wrong);
        expect($report->payload['quizzes']['weak_spots'][0]['source'])->toBe('Library');
        if ($type === 'weekly') {
            expect(implode(' ', $report->payload['next_actions']))->toContain('Conditional probability practice');
        }
        $this->actingAs($user)->get(route('filament.admin.resources.reports.view', ['record' => $report->id]))->assertOk();
        if (getenv('STUDY_REPORT_PREVIEW') === '1') {
            $delivery = TelegramDelivery::query()->where('user_id', $user->id)->where('notification_type', $type.'_summary')->sole();
            fwrite(STDOUT, PHP_EOL.strtoupper($type)." GENERATED REPORT".PHP_EOL.$delivery->message_text.PHP_EOL);
        }
    }
    Http::assertSentCount(2);
});
