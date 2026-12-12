<?php

use App\Actions\BuildExamStudyPlan;
use App\Ai\Agents\StudyAdvisor;
use App\Ai\Tools\GetExamStudyPlan;
use App\Filament\Resources\Subjects\Pages\EditSubject;
use App\Filament\Resources\Subjects\Pages\ListSubjects;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', config('app.timezone')));
    $this->user = User::factory()->create(['study_start_date' => '2026-12-07']);
    $this->semester = Semester::factory()->for($this->user)->create([
        'starts_on' => '2026-12-07', 'ends_on' => '2027-02-01',
    ]);
    $this->user->forceFill(['active_semester_id' => $this->semester->id])->save();
});

it('uses a fourteen-day cutoff, prioritizes nearer exams and reports workload that does not fit', function (): void {
    $first = Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Accounting', 'exam_on' => '2026-12-28', 'exam_remaining_minutes' => 75,
    ]);
    Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Economics', 'exam_on' => '2026-12-29', 'exam_remaining_minutes' => 50,
    ]);
    TimetableSlot::factory()->for($first)->create([
        'weekday' => 1, 'start_time' => '18:15:00', 'end_time' => '18:45:00',
        'effective_from' => '2026-12-14', 'effective_until' => '2026-12-20',
    ]);

    $planner = app(BuildExamStudyPlan::class);
    $plan = $planner->build($this->user, $this->semester, '18:00', 60);
    expect($plan['revision_days'])->toBe(14)
        ->and($plan['subjects'][0]['finish_by'])->toBe('2026-12-14')
        ->and($plan['subjects'][0]['status'])->toBe('shortfall')
        ->and($plan['subjects'][0]['shortfall_minutes'])->toBe(45)
        ->and($plan['subjects'][1]['status'])->toBe('fits')
        ->and($plan['subjects'][1]['projected_finish'])->toBe('2026-12-15')
        ->and(array_column($plan['blocks'], 'start'))->toBe(['18:00', '18:45', '18:00'])
        ->and(array_column($plan['blocks'], 'end'))->toBe(['18:15', '19:00', '18:50']);
    expect(fn () => $planner->build(User::factory()->create(), $this->semester, '18:00', 60))
        ->toThrow(AuthorizationException::class);
});

it('does not invent coverage if the exam date or remaining syllabus estimate is missing', function (): void {
    Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Unknown exam', 'exam_remaining_minutes' => 60,
    ]);
    Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Unknown time', 'exam_on' => '2027-01-12',
    ]);
    Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Already complete', 'exam_on' => '2027-01-12',
    ])->forceFill(['syllabus_completed' => true])->save();

    $advisor = new StudyAdvisor($this->user, $this->semester, []);
    $tool = collect($advisor->tools())->first(fn ($tool) => $tool instanceof GetExamStudyPlan);
    $result = json_decode((string) $tool->handle(new Request), true, flags: JSON_THROW_ON_ERROR);
    expect(collect($result['subjects'])->pluck('status', 'subject')->all())->toMatchArray([
        'Unknown exam' => 'missing_exam',
        'Unknown time' => 'missing_estimate',
        'Already complete' => 'complete',
    ]);
    expect($result['blocks'])->toBe([])
        ->and($result['daily_start'])->toBe('18:00')
        ->and($result['daily_minutes'])->toBe(90);
});

it('saves exam inputs from the subject form and renders the plan in Subjects', function (): void {
    $subject = Subject::factory()->for($this->user)->for($this->semester)->create();
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    Livewire::test(EditSubject::class, ['record' => $subject->id])
        ->fillForm([
            'exam_on' => '2027-01-05',
            'exam_remaining_minutes' => 60,
            'exam_study_focus' => 'Practice variance analysis',
        ])
        ->call('save')->assertHasNoFormErrors();

    expect($subject->fresh()->exam_on->toDateString())->toBe('2027-01-05');
    Livewire::test(ListSubjects::class)
        ->callAction('examStudyPlan')
        ->assertSee('Syllabus outlook')
        ->assertSee('2026-12-22')
        ->assertSee('Practice variance analysis')
        ->assertSee('Suggested study blocks')
        ->set('examPlanMinutes', 15)
        ->assertSee('18:00');
});
