<?php

use App\Actions\ManageSubjectSyllabus;
use App\Actions\RunSyllabusQuiz;
use App\Ai\Agents\GenerateSyllabusQuiz;
use App\Ai\Agents\GradeQuizReasoning;
use App\Filament\Pages\Quizzes;
use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['ai.providers.groq.key' => 'test-classifier-key']);
    Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => '0.001']]]]),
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

function blankQuizFixture(int $topicId): array
{
    return ['questions' => array_map(fn (int $n): array => [
        'topic_id' => $topicId, 'before_blank' => "Practice item {$n}: The missing term is", 'after_blank' => '.',
        'accepted_answers' => ['Conditional probability', 'CV-Alternative'],
        'explanation' => 'Blank quiz explanation '.$n,
    ], range(1, 5))];
}

it('grades typed answers and shows accepted answers only after score review', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    GenerateSyllabusQuiz::fake([blankQuizFixture($this->topics['Conditional probability'])]);

    $ui = Livewire::test(Quizzes::class)->assertSee('Question format')->assertSee('Short answer (AI graded)')
        ->set('subjectId', $this->quizSubject->id)->set('units', [(string) $unit->id])
        ->set('format', QuizAttempt::FILL_IN_THE_BLANK)->call('generate')
        ->assertHasNoErrors()->assertSee('Type an answer for each blank.')->assertSee('Practice item 5')
        ->assertSee('The missing term is ____.')->assertDontSee('CV-Alternative')->assertDontSee('Blank quiz explanation');

    $attempt = QuizAttempt::sole();
    $answers = [' CONDITIONAL   PROBABILITY ', 'cv-alternative', 'Conditional probability extra', 'conditional probability', '   '];
    $ui->set('answers', $answers)->call('submitQuiz')->assertHasErrors('answers');
    expect($attempt->fresh()->submitted_at)->toBeNull();
    $answers[4] = 'Wrong';
    $ui->set('answers', $answers)->call('submitQuiz')->assertHasNoErrors()->assertSee('Score: 3 / 5')
        ->assertDontSee('CV-Alternative')->assertDontSee('Blank quiz explanation')
        ->call('revealAnswers')->assertSee('CV-Alternative')->assertSee('Blank quiz explanation 1')->assertSee('Needs review')
        ->call('newQuiz')->call('openAttempt', $attempt->id)->assertSee('Score: 3 / 5');

    expect($attempt->fresh()->format())->toBe(QuizAttempt::FILL_IN_THE_BLANK)
        ->and($attempt->fresh()->answers[0])->toBe('CONDITIONAL PROBABILITY');
});

it('does not save AI questions with an invalid blank or an invalid format', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    $fixture = blankQuizFixture($this->topics['Conditional probability']);
    $fixture['questions'][4]['before_blank'] = 'This includes an extra blank ____ and';
    GenerateSyllabusQuiz::fake([$fixture, $fixture]);

    $quiz = app(RunSyllabusQuiz::class);
    expect(fn () => $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false, 'essay'))
        ->toThrow(ValidationException::class);
    expect(fn () => $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false, QuizAttempt::FILL_IN_THE_BLANK))
        ->toThrow(ValidationException::class);
    expect(QuizAttempt::count())->toBe(0);
});

it('retries one malformed batch and saves only the repaired quiz', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    $good = blankQuizFixture($this->topics['Conditional probability']);
    $bad = $good;
    $bad['questions'][4]['before_blank'] = '';
    $bad['questions'][4]['after_blank'] = '';
    GenerateSyllabusQuiz::fake([$bad, $good]);

    $attempt = app(RunSyllabusQuiz::class)->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false, QuizAttempt::FILL_IN_THE_BLANK);

    expect(QuizAttempt::count())->toBe(1)
        ->and($attempt->questions[4]['prompt'])->toBe('Practice item 5: The missing term is ____.')
        ->and($attempt->questions[4])->not->toHaveKey('before_blank');
});

function reasoningQuizFixture(int $topicId): array
{
    return ['questions' => array_map(fn (int $n): array => [
        'topic_id' => $topicId,
        'prompt' => "Scenario {$n}: How do you distinguish independent and mutually exclusive events?",
        'explanation' => 'Reference distinction: independence leaves probability unchanged; mutually exclusive events cannot occur together.',
    ], range(1, 5))];
}

it('marks typed reasoning by meaning and reveals the saved feedback only after review', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    GenerateSyllabusQuiz::fake([reasoningQuizFixture($this->topics['Conditional probability'])]);
    GradeQuizReasoning::fake([['grades' => array_map(fn (int $index): array => [
        'index' => $index, 'correct' => $index !== 2, 'feedback' => $index === 2 ? 'The distinction was reversed.' : 'Both ideas were explained.',
    ], [4, 2, 3, 0, 1])]]);

    $ui = Livewire::test(Quizzes::class)->set('subjectId', $this->quizSubject->id)->set('units', [(string) $unit->id])
        ->set('format', QuizAttempt::REASONING)->set('level', 'reason')->call('generate')->assertHasNoErrors()
        ->assertSee('How do you distinguish')->assertDontSee('Reference distinction');
    $answers = array_fill(0, 5, 'One event does not affect the odds of the other when independent; exclusive events never happen at the same time.');
    $answers[2] = 'Independence means the events cannot happen together.';
    $ui->set('answers', $answers)->call('submitQuiz')->assertHasNoErrors()
        ->assertSee('Score: 4 / 5')->assertDontSee('AI reference answer')->assertDontSee('The distinction was reversed.')
        ->call('revealAnswers')->assertSeeInOrder(['Question 1', 'How do you distinguish', 'Your answer', 'AI reference answer', 'AI feedback'])
        ->assertSee('Incorrect')->assertSee('The distinction was reversed.')->assertSee('Reference distinction');

    $attempt = QuizAttempt::sole();
    expect($attempt->format())->toBe(QuizAttempt::REASONING)
        ->and($attempt->questions[2]['grade']['correct'])->toBeFalse()
        ->and($attempt->answers)->toBe($answers);
    expect(app(RunSyllabusQuiz::class)->submit($this->quizUser, $attempt->id, [])->score)->toBe(4);
});

it('does not save an incomplete grading response and allows retrying the answers', function (): void {
    $unit = $this->quizSubject->syllabusUnits()->where('title', 'Probability')->sole();
    GenerateSyllabusQuiz::fake([reasoningQuizFixture($this->topics['Conditional probability'])]);
    GradeQuizReasoning::fake([['grades' => [['index' => 0, 'correct' => true, 'feedback' => 'Valid.']]]]);
    $quiz = app(RunSyllabusQuiz::class);
    $attempt = $quiz->generate($this->quizUser, $this->quizSubject->id, [$unit->id], 5, 'recall', false, QuizAttempt::REASONING);
    expect(fn () => $quiz->submit($this->quizUser, $attempt->id, array_fill(0, 5, 'An attempted explanation.')))
        ->toThrow(ValidationException::class);
    expect($attempt->fresh()->submitted_at)->toBeNull()
        ->and($attempt->fresh()->score)->toBeNull()
        ->and($attempt->fresh()->questions[0])->not->toHaveKey('grade');
});
