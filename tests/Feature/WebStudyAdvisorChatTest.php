<?php

use App\Actions\ChatWithStudyAdvisor;
use App\Actions\FormatStudyAdvisorReply;
use App\Ai\Agents\WebStudyAdvisor;
use App\Filament\Pages\StudyAdvisorChat;
use App\Models\Semester;
use App\Models\User;
use App\Models\WebAdvisorTurn;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['ai.providers.groq.key' => 'test-classifier-key']);
    \Illuminate\Support\Facades\Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => \Illuminate\Support\Facades\Http::response(['choices' => [['message' => ['content' => '0.001']]]]),
    ]);
    $this->user = User::factory()->create();
    $this->semester = Semester::factory()->for($this->user)->create();
    $this->user->forceFill(['active_semester_id' => $this->semester->id])->save();
});

it('opens in Filament, sends questions and restores private chat history on reload', function (): void {
    WebStudyAdvisor::fake(['Start with **Accounting**.', 'Next, review variances.']);
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    Livewire::test(StudyAdvisorChat::class)
        ->assertSee('separate from Telegram')
        ->assertSeeHtml('wire:stream.replace="advisorAnswer"')
        ->set('question', 'What should I study?')
        ->call('sendQuestion')->assertHasNoErrors()->assertSeeHtml('<strong>Accounting</strong>')->assertDontSee('**Accounting**')
        ->assertSet('question', '')
        ->set('question', 'And after that?')
        ->call('sendQuestion')->assertHasNoErrors()->assertSee('Next, review variances.');
    WebStudyAdvisor::assertPrompted('And after that?');

    Livewire::test(StudyAdvisorChat::class)->assertSee('What should I study?')->assertSee('Next, review variances.');
    expect(WebAdvisorTurn::query()->count())->toBe(2);
});

it('isolates chat by owner and semester and only saves a retry once', function (): void {
    WebStudyAdvisor::fake(['A private reply.']);
    $chat = app(ChatWithStudyAdvisor::class);
    $key = (string) Str::uuid();
    $saved = $chat->send($this->user, $this->semester, 'A private question.', $key);
    expect($chat->send($this->user, $this->semester, 'A private question.', $key)->id)->toBe($saved->id);
    expect(WebAdvisorTurn::query()->count())->toBe(1);
    $otherSemester = Semester::factory()->for($this->user)->create();
    expect($chat->recent($this->user, $otherSemester))->toBe([]);
    expect(fn () => $chat->recent(User::factory()->create(), $this->semester))
        ->toThrow(AuthorizationException::class);

    $other = User::factory()->create();
    $semester = Semester::factory()->for($other)->create();
    $other->forceFill(['active_semester_id' => $semester->id])->save();
    $this->actingAs($other)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(StudyAdvisorChat::class)->assertDontSee('A private reply.');
});

it('keeps the draft and does not save a chat turn when the advisor fails', function (): void {
    WebStudyAdvisor::fake(fn () => throw new RuntimeException('provider not reachable'));
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(StudyAdvisorChat::class)
        ->set('question', 'What is left in Unit Four?')
        ->call('sendQuestion')->assertHasErrors(['question'])
        ->assertSet('question', 'What is left in Unit Four?')
        ->assertSee('Your message was not sent.');
    expect(WebAdvisorTurn::query()->count())->toBe(0);
});

it('delivers multiple answer chunks and keeps formatted output safe', function (): void {
    WebStudyAdvisor::fake(['Start **Accounting** today.']);
    $chunks = [];
    $turn = app(ChatWithStudyAdvisor::class)->send(
        $this->user, $this->semester, 'What should I study?', (string) Str::uuid(),
        function (string $chunk) use (&$chunks): void {
            $chunks[] = $chunk;
        },
    );

    expect(count($chunks))->toBeGreaterThan(1)
        ->and(end($chunks))->toBe('Start **Accounting** today.')
        ->and($turn->answer)->toBe('Start **Accounting** today.');
    expect(FormatStudyAdvisorReply::html('Start **Acc', streaming: true))->not->toContain('**');
    $html = FormatStudyAdvisorReply::html('**Accounting** <script>alert(1)</script> ![image](https://example.test/pixel) [bad](javascript:alert(1))');
    expect($html)->toContain('<strong>Accounting</strong>')
        ->not->toContain('<script', '<img', 'href="javascript:');
});

it('starts a separate conversation and can reopen earlier chats without mixing messages', function (): void {
    WebStudyAdvisor::fake(['First answer.', 'Second answer.']);
    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());

    $component = Livewire::test(StudyAdvisorChat::class)
        ->assertSee('New chat')->assertSee('Chat history')->assertSeeHtml('aria-controls="sd-advisor-history"')
        ->set('question', 'First thread')
        ->call('sendQuestion')->assertHasNoErrors()->assertSee('First answer.');
    $first = WebAdvisorTurn::query()->sole()->thread_key;
    $component->call('startNewChat')->assertSet('chatKey', '')->assertDontSee('First answer.')
        ->set('question', 'Separate thread')->call('sendQuestion')
        ->assertHasNoErrors()->assertSee('Second answer.')->assertDontSee('First answer.');
    $second = WebAdvisorTurn::query()->latest('id')->firstOrFail()->thread_key;

    expect($second)->not->toBe($first);
    $component->call('openChat', $first)->assertSet('chatKey', $first)
        ->assertSee('First answer.')->assertDontSee('Second answer.');
    Livewire::withQueryParams(['chat' => $first])->test(StudyAdvisorChat::class)
        ->assertSet('chatKey', $first)->assertSee('First answer.')->assertDontSee('Second answer.');
});

it('keeps legacy conversations accessible but does not expose another account’s thread', function (): void {
    WebStudyAdvisor::fake(['Legacy answer.', 'Owner two answer.']);
    $chat = app(ChatWithStudyAdvisor::class);
    $chat->send($this->user, $this->semester, 'Legacy topic', (string) Str::uuid());
    $other = User::factory()->create();
    $otherSemester = Semester::factory()->for($other)->create();
    $privateKey = (string) Str::uuid();
    $chat->send($other, $otherSemester, 'Private StudyDesk question', (string) Str::uuid(), thread: $privateKey);

    $this->actingAs($this->user)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    Livewire::test(StudyAdvisorChat::class)->assertSee('Legacy answer.')->assertDontSee('Private StudyDesk question')
        ->call('openChat', $privateKey)->assertStatus(404);
});

it('requires a signed-in user to load the admin chat route', function (): void {
    $this->get('/admin/study-advisor')->assertRedirect('/admin/login');
});
