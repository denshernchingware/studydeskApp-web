<?php

use App\Jobs\SendTelegramWeeklySummary;
use App\Models\StudyReport;
use App\Models\TelegramAccount;
use App\Models\TelegramDelivery;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.timezone' => 'Asia/Kolkata', 'services.telegram.bot_token' => 'fake-study-test']);
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00', 'Asia/Kolkata'));
});

it('publishes exactly one default weekly report for an unlinked user and honors a different linked schedule', function () {
    Queue::fake();

    $unlinked = User::factory()->create();
    $linked = User::factory()->create();
    TelegramAccount::query()->create([
        'user_id' => $linked->id,
        'telegram_user_id' => '10',
        'chat_id' => '10',
        'linked_at' => now(),
        'weekly_summary_day' => 1,
        'weekly_summary_time' => '14:30:00',
        'weekly_summary_enabled' => true,
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-06 12:29:00', 'UTC'));
    $this->artisan('study:publish-reports')->assertSuccessful();
    expect(StudyReport::query()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-12-06 12:30:00', 'UTC'));
    $this->artisan('study:publish-reports')->assertSuccessful();
    $this->artisan('study:publish-reports')->assertSuccessful();
    $report = StudyReport::query()->sole();
    expect($report->user_id)->toBe($unlinked->id)
        ->and($report->period_start->toDateString())->toBe('2026-11-23')
        ->and($report->period_end->toDateString())->toBe('2026-11-29');
    Queue::assertNothingPushed();

    $this->travelTo(CarbonImmutable::parse('2026-12-07 14:30:00', 'Asia/Kolkata'));
    $this->artisan('study:publish-reports')->assertSuccessful();
    $linkedReport = StudyReport::query()->where('user_id', $linked->id)->sole();
    expect($linkedReport->period_start->toDateString())->toBe('2026-11-30');
    Queue::assertPushed(SendTelegramWeeklySummary::class, 1);
});

it('publishes monthly snapshots on the first, but only sends to opted-in Telegram accounts', function () {
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 837]])]);

    foreach ([true, false] as $i => $enabled) {
        TelegramAccount::query()->create([
            'user_id' => User::factory()->create()->id,
            'telegram_user_id' => (string) (30 + $i),
            'chat_id' => (string) (30 + $i),
            'linked_at' => now(),
            'monthly_summary_enabled' => $enabled,
            'weekly_summary_enabled' => false,
        ]);
    }

    $this->travelTo(CarbonImmutable::parse('2026-12-01 18:00:00', 'Asia/Kolkata'));
    $this->artisan('study:publish-reports')->assertSuccessful();
    $this->artisan('study:publish-reports')->assertSuccessful();

    expect(StudyReport::query()->where('type', 'monthly')->whereDate('period_start', '2026-11-01')
        ->whereDate('period_end', '2026-11-30')->count())->toBe(2);
    expect(TelegramDelivery::query()->sole()->notification_type)->toBe('monthly_summary');
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['chat_id'] === '30'
        && str_contains($request['text'], 'Monthly study report')
        && str_contains($request['text'], '/admin/reports/'));
});

it('catches up the web without sending overdue Telegram messages', function () {
    $user = User::factory()->create();
    TelegramAccount::query()->create([
        'user_id' => $user->id,
        'telegram_user_id' => '45',
        'chat_id' => '45',
        'linked_at' => now(),
        'monthly_summary_enabled' => true,
        'weekly_summary_enabled' => true,
    ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Kolkata'));
    $this->artisan('study:publish-reports --catch-up')->assertSuccessful();
    $this->artisan('study:publish-reports --catch-up')->assertSuccessful();

    expect(StudyReport::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and(TelegramDelivery::query()->count())->toBe(0);
    Http::assertNothingSent();
});
