<?php

use App\Actions\ManageSubjectSyllabus;
use App\Actions\RunSyllabusQuiz;
use App\Ai\Agents\GenerateSyllabusQuiz;
use App\Filament\Pages\Quizzes;
use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['ai.providers.groq.key' => 'test-classifier-key']);
    \Illuminate\Support\Facades\Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => '0.001']]]]),
    ]);
    $this->quizUser = User::factory()->create();
    $this->quizSemester = Semester::factory()->for($this->quizUser)->create();
    $this->quizSubject = Subject::factory()->for($this->quizUser)->for($this->quizSemester)->create(['name' => 'Statistics quiz fixture']);
    app(ManageSubjectSyllabus::class)->merge($this->quizUser, $this->quizSubject, [
        ['title' => 'Probability', 'topics' => ['Conditional probability']],
        ['title' => 'Operations', 'topics' => ['Assignment problems']],
    ]);
    $this->topics = $this->quizSubject->syllabusTopics()->pluck('syllabus_topics.id', 'syllabus_topics.title');
    RateLimiter::clear('quiz-generation:'.$this->quizUser->id);
    $this->actingAs($this->quizUser)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
});

function quizFixture(array $ids): array
{
    return ['questions' => array_map(fn ($id, $i) => [
        'topic_id' => $id, 'prompt' => 'Sample question '.($i + 1), 'options' => ['Correct choice', 'Distractor B', 'Distractor C', 'Distractor D'],
        'correct_index' => 0, 'explanation' => 'Hidden explanation '.($i + 1),
    ], $ids, array_keys($ids))];
}

it('generates selected-unit questions, hides answers, scores attempts and reopens results', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    GenerateSyllabusQuiz::fake([quizFixture(array_fill(0, 5, $this->topics['Conditional probability']))]);
    Subject::factory()->for($this->quizUser)->for($this->quizSemester)->create(['name' => 'Empty subject fixture']);

    $ui = Livewire::test(Quizzes::class)->assertSee('Statistics quiz fixture')->assertDontSee('Empty subject fixture')
        ->set('subjectId', $this->quizSubject->id)->assertSee('Probability')
        ->set('units', [(string) $unit->id])->set('level', 'apply')->call('generate')
        ->assertHasNoErrors()->assertSee('Sample question 5')->assertDontSee('Hidden explanation')->assertDontSee('(Correct answer)')
        ->call('submitQuiz')->assertHasErrors('answers');

    $attempt = QuizAttempt::sole();
    $answers = array_column($attempt->questions, 'correct_index');
    $answers[0] = ($answers[0] + 1) % 4;
    $ui->set('answers', $answers)->call('submitQuiz')->assertHasNoErrors()->assertSee('Score: 4 / 5')
        ->assertSee('Quiz complete')->assertSee('Review answers')->assertDontSee('Hidden explanation 1')->assertDontSee('(Correct answer)')
        ->call('revealAnswers')->assertDontSee('Quiz complete')->assertSee('Hidden explanation 1')->assertSee('Needs review')
        ->call('newQuiz')->call('openAttempt', $attempt->id)->assertSee('Score: 4 / 5');
    app(RunSyllabusQuiz::class)->submit($this->quizUser, $attempt->id, array_column($attempt->questions, 'correct_index'));
    expect($attempt->fresh()->score)->toBe(4)->and($attempt->fresh()->answers)->toBe($answers);
});

it('rejects out-of-scope data, incorrect question counts, and other users attempts', function (): void {
    GenerateSyllabusQuiz::fake([quizFixture(array_fill(0, 4, $this->topics['Conditional probability']))]);
    $quiz = app(RunSyllabusQuiz::class);
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    expect(fn () => $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id + 999], 5, 'recall', false))->toThrow(ValidationException::class);
    expect(fn () => $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false))->toThrow(ValidationException::class);
    expect(QuizAttempt::count())->toBe(0);
    $attempt = QuizAttempt::create(['user_id' => $this->quizUser->id, 'subject_id' => $this->quizSubject->id, 'level' => 'recall', 'questions' => []]);
    $other = User::factory()->create();
    expect(fn () => $quiz->find($other, $attempt->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $quiz->submit($other, $attempt->id, []))->toThrow(ModelNotFoundException::class);
    expect(fn () => $quiz->generate($other, $this->quizSubject->id, [], 5, 'recall', false))->toThrow(ValidationException::class);
});

it('puts missed topics first when requested and respects the selected level and count', function (): void {
    $miss = $this->topics['Conditional probability'];
    $other = $this->topics['Assignment problems'];
    $quiz = app(RunSyllabusQuiz::class);
    GenerateSyllabusQuiz::fake([quizFixture(array_fill(0, 5, $miss))]);
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    $first = $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false);
    $quiz->submit($this->quizUser, $first->id, array_map(fn ($q) => ($q['correct_index'] + 1) % 4, $first->questions));

    GenerateSyllabusQuiz::fake(array_map(fn (array $questions) => ['questions' => $questions], array_chunk(quizFixture(array_merge(...array_fill(0, 5, [$miss, $other])))['questions'], 5)));
    $next = $quiz->generate($this->quizUser, $this->quizSubject->id, [], 10, 'reason', true);
    expect($next->level)->toBe('reason')->and($next->questions)->toHaveCount(10)
        ->and($next->questions[0]['topic_id'])->toBe($miss);
});

it('allows 25 questions and rejects larger quizzes before creating any extra attempts', function (): void {
    $id = $this->topics['Conditional probability'];
    GenerateSyllabusQuiz::fake(array_map(fn (array $questions) => ['questions' => $questions], array_chunk(quizFixture(array_fill(0, 25, $id))['questions'], 5)));
    $quiz = app(RunSyllabusQuiz::class);
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    expect(fn () => $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 26, 'recall', false))
        ->toThrow(ValidationException::class);
    expect(QuizAttempt::count())->toBe(0);
    expect($quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 25, 'recall', false)->questions)
        ->toHaveCount(25);
});
