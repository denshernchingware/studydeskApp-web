<?php

use App\Actions\BuildExamStudyPlan;
use App\Actions\ManageSubjectSyllabus;
use App\Ai\Agents\ExtractSyllabus;
use App\Ai\Tools\GetSyllabusProgress;
use App\Filament\Resources\Subjects\Pages\EditSubject;
use App\Filament\Resources\Subjects\Pages\ListSubjects;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['ai.providers.groq.key' => 'test-classifier-key']);
    \Illuminate\Support\Facades\Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => '0.001']]]]),
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', config('app.timezone')));
    $this->user = User::factory()->create(['study_start_date' => '2026-12-07']);
    $this->semester = Semester::factory()->for($this->user)->create([
        'starts_on' => '2026-12-07', 'ends_on' => '2027-02-01',
    ]);
    $this->user->forceFill(['active_semester_id' => $this->semester->id])->save();
    $this->subject = Subject::factory()->for($this->user)->for($this->semester)->create([
        'name' => 'Business Statistics', 'exam_on' => '2026-12-28',
    ]);
    $this->tracker = app(ManageSubjectSyllabus::class);
});

it('previews an uploaded text syllabus, saves only the reviewed draft, and shows topic progress', function (): void {
    $this->travelBack();
    ExtractSyllabus::fake([['units' => [
        ['title' => 'Unit V: Models', 'topics' => ['NWCR', 'LCM', 'VAM', 'MODI']],
    ]]]);

    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $component = Livewire::test(EditSubject::class, ['record' => $this->subject->id])
        ->set('syllabusFile', UploadedFile::fake()->createWithContent('maths.txt', "Unit V: Models\nTransportation: NWCR, LCM, VAM, MODI\n"))
        ->call('previewSyllabus')
        ->assertHasNoErrors()
        ->assertSee('New topics: 4');

    expect($this->subject->syllabusTopics()->count())->toBe(0);

    $component->set('syllabusDraft', "# Unit V: Models\n- NWCR\n- LCM\n- VAM\n- MODI\n- Assignment Problems")
        ->call('saveSyllabusDraft')->assertHasNoErrors()->assertSee('0 of 5 topics complete');
    $first = $this->subject->syllabusTopics()->where('syllabus_topics.title', 'NWCR')->sole();
    $component->call('setSyllabusTopicComplete', $first->id, true)
        ->call('setSyllabusTopicMinutes', $first->id, '25')
        ->assertHasNoErrors()->assertSee('1 of 5 topics complete')->assertSee('20%')
        ->set('syllabusDraft', "# Unit V: Models\n- nwcr\n- Saddle point")
        ->assertSee('Already saved: 1')
        ->call('saveSyllabusDraft')->assertHasNoErrors()->assertSee('1 of 6 topics complete');

    expect($first->fresh()->completed_at)->not->toBeNull()
        ->and($first->fresh()->estimated_minutes)->toBe(25)
        ->and($this->subject->fresh()->syllabus_completed)->toBeFalse();

    Livewire::test(ListSubjects::class)->assertSee('1/6 (16.7%)');
});

it('rejects malformed drafts and prevents changes to topics owned by someone else', function (): void {
    expect(fn () => $this->tracker->fromDraft("- Topic without unit"))->toThrow(ValidationException::class);
    $this->tracker->merge($this->user, $this->subject, $this->tracker->fromDraft("# Unit IV\n- Simplex"));
    $topic = $this->subject->syllabusTopics()->sole();
    $other = User::factory()->create();
    expect(fn () => $this->tracker->complete($other, $this->subject, $topic->id, true))->toThrow(ModelNotFoundException::class);
    $second = Subject::factory()->for($this->user)->for($this->semester)->create();
    expect(fn () => $this->tracker->estimate($this->user, $second, $topic->id, 10))->toThrow(ModelNotFoundException::class);
    expect($topic->fresh()->completed_at)->toBeNull();
});

it('derives unit and subject progress and gives the planner only pending topic minutes', function (): void {
    $this->tracker->merge($this->user, $this->subject, $this->tracker->fromDraft("# Unit IV\n- Simplex\n# Unit V\n- NWCR\n- MODI"));
    $topics = $this->subject->syllabusTopics()->get()->keyBy('title');
    $this->tracker->complete($this->user, $this->subject, $topics['Simplex']->id, true);
    $this->tracker->estimate($this->user, $this->subject, $topics['NWCR']->id, 35);

    $planner = app(BuildExamStudyPlan::class);
    $initial = $planner->build($this->user, $this->semester, '18:00', 60)['subjects'][0];
    expect($initial['status'])->toBe('missing_estimate');
    $this->tracker->estimate($this->user, $this->subject, $topics['MODI']->id, 40);

    $plan = $planner->build($this->user, $this->semester, '18:00', 60);
    expect($plan['subjects'][0]['syllabus_percent'])->toBe(33.3)
        ->and($plan['subjects'][0]['remaining_minutes'])->toBe(75)
        ->and($plan['subjects'][0]['shortfall_minutes'])->toBe(15)
        ->and($plan['subjects'][0]['units'][0]['percent'])->toBe(100.0)
        ->and($plan['subjects'][0]['units'][1]['percent'])->toBe(0.0)
        ->and(array_column($plan['subjects'][0]['pending_topics'], 'title'))->toBe(['NWCR', 'MODI']);

    $tool = new GetSyllabusProgress($this->user, $this->semester);
    $data = json_decode((string) $tool->handle(new Request(['subject' => 'Business Statistics'])), true, flags: JSON_THROW_ON_ERROR);
    expect($data['subjects'][0]['units'][1]['remaining'])->toBe(2)
        ->and(array_column($data['subjects'][0]['units'][1]['topics'], 'title'))->toBe(['NWCR', 'MODI']);
});
