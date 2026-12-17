<?php

use App\Models\User;
use App\Models\YoutubeConnection;
use App\Models\YoutubeVideo;
use App\Services\Youtube\YoutubeClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.youtube.client_id', 'fake-client');
    config()->set('services.youtube.client_secret', 'fake-secret');
    Http::preventStrayRequests();
});

it('binds OAuth to the logged-in owner and encrypts its credentials', function () {
    $this->get(route('youtube.connect'))->assertRedirect('/admin/login');
    $owner = User::factory()->create();
    $this->actingAs($owner)->get(route('youtube.connect'))->assertRedirect();
    $state = session('youtube_oauth.state');
    $this->assertNotEmpty($state);
    $this->get(route('youtube.callback', ['state' => 'incorrect', 'code' => 'demo']))->assertForbidden();
    Http::assertNothingSent();

    $this->get(route('youtube.connect'))->assertRedirect();
    $state = session('youtube_oauth.state');
    Http::fake(['oauth2.googleapis.com/token' => Http::response([
        'access_token' => 'demo-access-key', 'refresh_token' => 'demo-refresh-key', 'expires_in' => 3600,
    ])]);
    $this->get(route('youtube.callback', ['state' => $state, 'code' => 'demo']))->assertRedirect('/admin/youtube-study-queue');
    $connection = YoutubeConnection::query()->sole();
    expect($connection->user_id)->toBe($owner->id)
        ->and($connection->access_token)->toBe('demo-access-key')
        ->and(DB::table('youtube_connections')->value('refresh_token'))->not->toBe('demo-refresh-key');
    $this->get(route('youtube.callback', ['state' => $state, 'code' => 'demo']))->assertForbidden();
});

it('imports and refreshes metadata without duplicating a video, only for its owner', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $connection = YoutubeConnection::create([
        'user_id' => $owner->id, 'playlist_id' => 'PLPrivate', 'expires_at' => now()->addHour(),
        'access_token' => 'demo-access-key', 'refresh_token' => 'demo-refresh-key',
    ]);
    Http::fake([
        'www.googleapis.com/youtube/v3/playlistItems*' => Http::response(['items' => [['contentDetails' => ['videoId' => 'ExampleABCD']]]]),
        'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [[
            'id' => 'ExampleABCD',
            'snippet' => ['title' => 'Break-even analysis'],
            'contentDetails' => ['duration' => 'PT2H15M'],
            'status' => ['embeddable' => true, 'madeForKids' => false],
        ]]]),
        'oauth2.googleapis.com/revoke' => Http::response([]),
    ]);
    $client = app(YoutubeClient::class);
    expect($client->sync($connection))->toBe(1)
        ->and($client->sync($connection))->toBe(0);
    $video = YoutubeVideo::query()->sole();
    expect($video->user_id)->toBe($owner->id)
        ->and($video->duration_seconds)->toBe(8100)
        ->and($video->made_for_kids)->toBeFalse()
        ->and($video->embeddable)->toBeTrue();
    $this->actingAs($other)->post(route('youtube.disconnect'))->assertRedirect();
    expect(YoutubeVideo::count())->toBe(1);
    $this->actingAs($owner)->post(route('youtube.disconnect'))->assertRedirect();
    expect(YoutubeVideo::count())->toBe(0)->and(YoutubeConnection::count())->toBe(0);
});

it('lists only private custom playlists and refreshes an expired access token', function () {
    $owner = User::factory()->create();
    $connection = YoutubeConnection::create([
        'user_id' => $owner->id, 'expires_at' => now()->subMinute(),
        'access_token' => 'old-token', 'refresh_token' => 'demo-refresh-key',
    ]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600]),
        'www.googleapis.com/youtube/v3/playlists*' => Http::response(['items' => [
            ['id' => 'PLPrivate', 'snippet' => ['title' => 'MBA Videos'], 'status' => ['privacyStatus' => 'private']],
            ['id' => 'PLUnlisted', 'snippet' => ['title' => 'Unlisted'], 'status' => ['privacyStatus' => 'unlisted']],
            ['id' => 'WL', 'snippet' => ['title' => 'Watch Later'], 'status' => ['privacyStatus' => 'private']],
        ]]),
    ]);
    $client = app(YoutubeClient::class);
    expect($client->playlists($connection))->toBe(['PLPrivate' => 'MBA Videos']);
    $client->selectPlaylist($connection, 'PLPrivate');
    expect($connection->fresh()->playlist_title)->toBe('MBA Videos')
        ->and($connection->fresh()->access_token)->toBe('new-token');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer new-token'));
    expect(fn () => $client->selectPlaylist($connection, 'WL'))->toThrow(RuntimeException::class);
});
