<?php

use App\Actions\ChatWithStudyAdvisor;
use App\Actions\ManageSubjectSyllabus;
use App\Actions\RunSyllabusQuiz;
use App\Actions\SaveAttendanceRecord;
use App\Actions\SaveTimetableSlot;
use App\Actions\Telegram\BuildStudyAdvisorContext;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\WebAdvisorTurn;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function isolationFixture(string $label): array
{
    $user = User::factory()->create();
    $semester = Semester::factory()->for($user)->create(['name' => $label.' semester']);
    $user->forceFill(['active_semester_id' => $semester->id, 'timetable_mode' => 'weekly'])->save();
    $subject = Subject::factory()->for($user)->for($semester)->create(['name' => $label.' subject']);
    $slot = TimetableSlot::factory()->for($subject)->create(['weekday' => today()->dayOfWeek, 'label' => $label.' slot']);
    AttendanceRecord::factory()->for($slot)->create(['status' => AttendanceStatus::Present]);
    $tracker = app(ManageSubjectSyllabus::class);
    $tracker->merge($user, $subject, [['title' => $label.' unit', 'topics' => [$label.' topic']]]);
    $quiz = QuizAttempt::create(['user_id' => $user->id, 'subject_id' => $subject->id, 'level' => 'recall', 'questions' => []]);
    $thread = (string) Str::uuid();
    WebAdvisorTurn::query()->create([
        'user_id' => $user->id, 'semester_id' => $semester->id, 'thread_key' => $thread,
        'request_id' => (string) Str::uuid(), 'question' => $label.' advisor question', 'answer' => $label.' advisor answer',
    ]);

    return compact('user', 'semester', 'subject', 'slot', 'quiz', 'thread');
}

it('keeps two students planning, attendance, quiz history and chat views separate', function (): void {
    $a = isolationFixture('Cobalt fixture');
    $b = isolationFixture('Crimson fixture');
    $this->withoutVite()->actingAs($a['user']);
    $this->get('/admin')->assertOk()->assertDontSee('Crimson fixture');
    $this->get('/admin/semesters')->assertOk()->assertSee('Cobalt fixture semester')->assertDontSee('Crimson fixture');
    $this->get('/admin/timetable-slots')->assertOk()->assertSee('Cobalt fixture subject')->assertDontSee('Crimson fixture');
    $this->get('/admin/attendance?semester='.$b['semester']->id)->assertOk()->assertSee('Cobalt fixture subject')->assertDontSee('Crimson fixture');
    $this->get('/admin/quizzes')->assertOk()->assertSee('Cobalt fixture subject')->assertDontSee('Crimson fixture');
    $this->get('/admin/study-advisor?chat='.$a['thread'])->assertOk()->assertSee('Cobalt fixture advisor answer')->assertDontSee('Crimson fixture');
    $this->get('/admin/study-advisor?chat='.$b['thread'])->assertNotFound();
    $this->get('/admin/semesters/'.$b['semester']->id.'/edit')->assertNotFound();
    $this->get('/admin/timetable-slots/'.$b['slot']->id.'/edit')->assertNotFound();
    $this->get('/admin/subjects/'.$a['subject']->id.'/edit')->assertOk()->assertSee('Cobalt fixture topic')->assertDontSee('Crimson fixture');
});

it('rejects changes and lookups targeting a different student', function (): void {
    $a = isolationFixture('Cobalt fixture');
    $b = isolationFixture('Crimson fixture');
    $bTopic = $b['subject']->syllabusTopics()->sole();
    $attendance = app(SaveAttendanceRecord::class);
    $tracker = app(ManageSubjectSyllabus::class);

    expect(fn () => $attendance->set($a['user'], $b['slot']->id, $a['semester']->id, today()->toDateString(), AttendanceStatus::Absent))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => app(SaveTimetableSlot::class)->create($a['user'], ['subject_id' => $b['subject']->id]))
        ->toThrow(ValidationException::class);
    expect(fn () => $tracker->complete($a['user'], $a['subject'], $bTopic->id, true))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => $tracker->merge($a['user'], $b['subject'], [['title' => 'Blocked', 'topics' => ['Blocked']]]))
        ->toThrow(ModelNotFoundException::class);
    expect(fn () => app(RunSyllabusQuiz::class)->submit($a['user'], $b['quiz']->id, []))
        ->toThrow(ModelNotFoundException::class);
    expect(app(ChatWithStudyAdvisor::class)->conversation($a['user'], $b['thread']))->toBeNull();
    expect(app(BuildStudyAdvisorContext::class)->build($a['user'], $b['semester']))->toBe(['available' => false]);
    expect($bTopic->fresh()->completed_at)->toBeNull()
        ->and($b['subject']->syllabusTopics()->count())->toBe(1)
        ->and($b['slot']->attendanceRecords()->sole()->status)->toBe(AttendanceStatus::Present);
});
