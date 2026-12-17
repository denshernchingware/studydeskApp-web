<?php

use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('sends one due YouTube segment only to its opted-in owner', function () {
    $this->travelTo(now()->startOfMinute());
    config(['services.telegram.bot_token' => 'test-token']);
    Http::preventStrayRequests();
    Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

    $makeBlock = function (string $chatId, array $block = [], array $account = []): YoutubeStudyBlock {
        $user = User::factory()->create();
        TelegramAccount::query()->create(array_merge([
            'user_id' => $user->id, 'chat_id' => $chatId, 'telegram_user_id' => $chatId,
            'linked_at' => now(), 'reminders_enabled' => true,
        ], $account));
        $video = (new YoutubeVideo)->forceFill([
            'user_id' => $user->id, 'youtube_video_id' => 'dQw4w9WgXcQ',
            'title' => 'Break-even', 'duration_seconds' => 3600,
        ]);
        $video->save();

        return tap((new YoutubeStudyBlock)->forceFill(array_merge([
            'user_id' => $user->id, 'youtube_video_id' => $video->id,
            'starts_at' => now(), 'ends_at' => now()->addMinutes(15),
            'start_second' => 0, 'end_second' => 900,
        ], $block)))->save();
    };

    $due = $makeBlock('1821', ['start_second' => 1800, 'end_second' => 2700]);
    $completed = $due->replicate()->forceFill([
        'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addMinutes(15),
        'start_second' => 0, 'end_second' => 900, 'completed_at' => now()->subDay()->addMinutes(15),
    ]);
    $completed->save();
    $makeBlock('1822', ['completed_at' => now()]);
    $makeBlock('1823', ['starts_at' => now()->subMinutes(30), 'ends_at' => now()->subMinutes(15)]);
    $makeBlock('1824', [], ['reminders_enabled' => false]);
    $makeBlock('1825', ['starts_at' => now()->addMinutes(15), 'ends_at' => now()->addMinutes(30)]);
    $makeBlock('1826', [], ['disabled_at' => now()]);

    $this->artisan('youtube:remind')->assertSuccessful();
    $this->artisan('youtube:remind')->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['chat_id'] === '1821'
        && str_contains($request['text'], '15:00–30:00')
        && str_contains($request['text'], 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=900s'));
    expect($due->fresh()->reminded_at)->not->toBeNull();
});
