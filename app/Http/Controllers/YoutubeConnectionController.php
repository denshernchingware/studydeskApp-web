<?php

namespace App\Http\Controllers;

use App\Models\YoutubeConnection;
use App\Services\Youtube\YoutubeClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class YoutubeConnectionController extends Controller
{
    public function connect(Request $request, YoutubeClient $client): RedirectResponse
    {
        if (!$client->configured()) return redirect('/admin/youtube-study-queue')->with('youtube_error', 'YouTube credentials are not configured.');
        $state = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('youtube_oauth', [
            'state' => $state, 'verifier' => $verifier, 'owner' => $request->user()->getKey(), 'expires_at' => now()->addMinutes(10)->timestamp,
        ]);
        $query = http_build_query([
            'client_id' => config('services.youtube.client_id'), 'redirect_uri' => $client->redirectUri(),
            'response_type' => 'code', 'scope' => YoutubeClient::SCOPE, 'access_type' => 'offline',
            'prompt' => 'select_account consent', 'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request, YoutubeClient $client): RedirectResponse
    {
        $pending = $request->session()->pull('youtube_oauth');
        $state = $request->query('state');
        $code = $request->query('code');
        abort_unless(is_array($pending) && $pending['owner'] === $request->user()->getKey()
            && $pending['expires_at'] >= now()->timestamp && is_string($state) && hash_equals($pending['state'], $state), 403);
        if (!is_string($code) || blank($code)) {
            return redirect('/admin/youtube-study-queue')->with('youtube_error', 'YouTube was not connected.');
        }
        try {
            $data = $client->exchange($code, $pending['verifier']);
            YoutubeConnection::query()->updateOrCreate(['user_id' => $request->user()->getKey()], [
                'access_token' => $data['access_token'], 'refresh_token' => $data['refresh_token'],
                'expires_at' => now()->addSeconds((int) $data['expires_in']),
                'playlist_id' => null, 'playlist_title' => null, 'last_synced_at' => null,
            ]);
        } catch (Throwable) {
            return redirect('/admin/youtube-study-queue')->with('youtube_error', 'YouTube could not connect. Try again.');
        }
        return redirect('/admin/youtube-study-queue')->with('youtube_success', 'YouTube connected. Choose your private playlist.');
    }

    public function disconnect(Request $request, YoutubeClient $client): RedirectResponse
    {
        $request->session()->forget('youtube_oauth');
        if ($connection = YoutubeConnection::query()->where('user_id', $request->user()->getKey())->first()) {
            $client->disconnect($connection);
        }
        return redirect('/admin/youtube-study-queue')->with('youtube_success', 'YouTube disconnected.');
    }
}
