<?php

use App\Enums\TelegramDeliveryStatus;
use App\Filament\Pages\TelegramSettings;
use App\Jobs\SendTelegramDailyTaskSchedule;
use App\Models\StudyTask;
use App\Models\TelegramAccount;
use App\Models\TelegramDelivery;
use App\Models\User;
use App\Services\Telegram\TelegramBotClient;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->originalTimezone = date_default_timezone_get();
    date_default_timezone_set('Asia/Kolkata');
    config(['app.timezone' => 'Asia/Kolkata', 'services.telegram.bot_token' => 'fake-daily-test']);
    Http::preventStrayRequests();
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 837]])]);
});

afterEach(function (): void {
    date_default_timezone_set($this->originalTimezone);
});

function linkDailyScheduleOwner(User $user, string $chat, array $preferences = []): TelegramAccount
{
    return $user->telegramAccount()->create($preferences + [
        'telegram_user_id' => $chat, 'chat_id' => $chat, 'linked_at' => now(), 'reminders_enabled' => true,
    ]);
}

it('sends one text-only schedule per eligible account at 08:00 IST, including empty schedules', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 02:29:55', 'UTC'));

    $owner = User::factory()->create();
    linkDailyScheduleOwner($owner, '171');
    linkDailyScheduleOwner(User::factory()->create(), '172');
    $paused = User::factory()->create();
    linkDailyScheduleOwner($paused, '173', ['reminders_enabled' => false]);
    linkDailyScheduleOwner(User::factory()->create(), '174', ['disabled_at' => now()]);
    $blocked = User::factory()->create();
    $blocked->forceFill(['blocked_at' => now()])->save();
    linkDailyScheduleOwner($blocked, '175');

    StudyTask::factory()->for($owner)->create(['title' => 'Review probability', 'due_at' => CarbonImmutable::parse('2026-12-18 13:30')]);
    StudyTask::factory()->for($owner)->create(['title' => 'Finish regression exercises', 'due_at' => CarbonImmutable::parse('2026-12-17 17:00')]);
    StudyTask::factory()->for($owner)->create(['title' => 'Completed practice quiz', 'due_at' => CarbonImmutable::parse('2026-12-18 12:00'), 'completed_at' => now()]);
    StudyTask::factory()->for($owner)->create(['title' => 'Future reading', 'due_at' => CarbonImmutable::parse('2026-12-19 12:00')]);
    StudyTask::factory()->for($paused)->create(['title' => 'Another owner private task', 'due_at' => CarbonImmutable::parse('2026-12-18 13:30')]);

    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 0 daily task schedule(s).')->assertSuccessful();
    Http::assertNothingSent();
    expect(TelegramDelivery::query()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-18 02:30:00', 'UTC'));
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 2 daily task schedule(s).')->assertSuccessful();
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 0 daily task schedule(s).')->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request['chat_id'] === '171'
        && ! array_key_exists('reply_markup', $request->data())
        && ! array_key_exists('parse_mode', $request->data())
        && str_contains($request['text'], 'Schedule for today')
        && str_contains($request['text'], 'Fri 18 Dec 2026')
        && str_contains($request['text'], 'Due today (1)')
        && str_contains($request['text'], '13:30: Review probability')
        && str_contains($request['text'], 'Overdue (1)')
        && str_contains($request['text'], 'Finish regression exercises')
        && ! str_contains($request['text'], 'Completed practice quiz')
        && ! str_contains($request['text'], 'Another owner private task')
        && ! str_contains($request['text'], 'Future reading'));
    Http::assertSent(fn ($request) => $request['chat_id'] === '172'
        && str_contains($request['text'], 'No unfinished tasks due today or overdue.'));
    expect(TelegramDelivery::query()->where('notification_type', 'daily_task_schedule')->where('status', TelegramDeliveryStatus::Sent->value)->count())->toBe(2);

    if (getenv('STUDY_TASK_SCHEDULE_PREVIEW') === '1') {
        $request = Http::recorded(fn ($request) => $request['chat_id'] === '171')->first()[0];
        fwrite(STDOUT, "\nTASK SCHEDULE PREVIEW — FAKE TELEGRAM\n".$request['text']."\nEND PREVIEW\n");
    }

    $this->travelTo(CarbonImmutable::parse('2026-12-18 02:31:00', 'UTC'));
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 0 daily task schedule(s).')->assertSuccessful();
    Http::assertSentCount(2);
});

it('rechecks preferences before sending queued messages and rejects a stale date', function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 08:00', 'Asia/Kolkata'));
    $pause = User::factory()->create();
    $account = linkDailyScheduleOwner($pause, '181');
    $stale = User::factory()->create();
    linkDailyScheduleOwner($stale, '182');
    $this->artisan('telegram:send-daily-task-schedules')->assertSuccessful();
    Queue::assertPushed(SendTelegramDailyTaskSchedule::class, 2);
    $client = app(TelegramBotClient::class);

    $account->update(['reminders_enabled' => false]);
    $first = TelegramDelivery::query()->where('user_id', $pause->id)->sole();
    (new SendTelegramDailyTaskSchedule($first->id))->handle($client);

    $this->travelTo(CarbonImmutable::parse('2026-12-19 00:00', 'Asia/Kolkata'));
    $second = TelegramDelivery::query()->where('user_id', $stale->id)->sole();
    (new SendTelegramDailyTaskSchedule($second->id))->handle($client);

    expect($first->fresh()->status)->toBe(TelegramDeliveryStatus::Failed)
        ->and($second->fresh()->status)->toBe(TelegramDeliveryStatus::Failed);
    Http::assertNothingSent();
});

it('supports an isolated text preview without a linked account or any delivery', function (): void {
    $owner = User::factory()->create();
    $this->artisan('telegram:send-daily-task-schedules', ['--dry-run' => true, '--user' => $owner->id, '--date' => '2026-12-18'])
        ->expectsOutputToContain('Fri 18 Dec 2026')->assertSuccessful();
    expect(TelegramDelivery::query()->count())->toBe(0);
    Http::assertNothingSent();
});

it('allows the owner to choose another send time without duplicate sends after changing the time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-18 08:00', 'Asia/Kolkata'));
    $owner = User::factory()->create();
    $ownerAccount = linkDailyScheduleOwner($owner, '191');
    $other = linkDailyScheduleOwner(User::factory()->create(), '192', ['daily_task_schedule_time' => '11:00:00']);
    expect($ownerAccount->fresh()->daily_task_schedule_time)->toBe('08:00:00');

    $this->actingAs($owner)->withoutVite();
    Filament::setCurrentPanel(Filament::getDefaultPanel());
    $settings = Livewire::test(TelegramSettings::class)->assertSee('Daily task time');

    $settings->callAction('dailyTaskScheduleTime', data: ['daily_task_schedule_time' => '25:00'])
        ->assertHasActionErrors(['daily_task_schedule_time' => 'date_format']);
    expect($ownerAccount->fresh()->daily_task_schedule_time)->toBe('08:00:00');

    $settings->fillForm(['daily_task_schedule_time' => '09:15'])->callMountedAction()
        ->assertHasNoActionErrors();
    expect($ownerAccount->fresh()->daily_task_schedule_time)->toBe('09:15:00')
        ->and($other->fresh()->daily_task_schedule_time)->toBe('11:00:00')
        ->and($ownerAccount->fresh()->weekly_summary_time)->toBe('18:00:00');

    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 0 daily task schedule(s).')->assertSuccessful();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 09:15', 'Asia/Kolkata'));
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 1 daily task schedule(s).')->assertSuccessful();
    $settings->callAction('dailyTaskScheduleTime', data: ['daily_task_schedule_time' => '10:45'])
        ->assertHasNoActionErrors();
    $this->travelTo(CarbonImmutable::parse('2026-12-18 10:45', 'Asia/Kolkata'));
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 0 daily task schedule(s).')->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['chat_id'] === '191');

    $this->travelTo(CarbonImmutable::parse('2026-12-19 10:45', 'Asia/Kolkata'));
    $this->artisan('telegram:send-daily-task-schedules')->expectsOutput('Queued 1 daily task schedule(s).')->assertSuccessful();
    Http::assertSentCount(2);
});
