<?php

namespace App\Services\Youtube;

use App\Models\YoutubeConnection;
use App\Models\YoutubeVideo;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class YoutubeClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/youtube.readonly';

    public function configured(): bool
    {
        return filled(config('services.youtube.client_id')) && filled(config('services.youtube.client_secret'));
    }

    public function redirectUri(): string
    {
        return config('services.youtube.redirect_uri') ?: route('youtube.callback');
    }

    public function exchange(string $code, string $verifier): array
    {
        $data = $this->token(['grant_type' => 'authorization_code', 'code' => $code,
            'redirect_uri' => $this->redirectUri(), 'code_verifier' => $verifier]);
        if (blank($data['refresh_token'] ?? null)) {
            throw new RuntimeException('Google did not grant offline access. Please connect YouTube again.');
        }
        return $data;
    }

    private function token(array $payload): array
    {
        $response = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', $payload + [
            'client_id' => config('services.youtube.client_id'),
            'client_secret' => config('services.youtube.client_secret'),
        ]);
        if (!$response->successful() || !is_string($response->json('access_token')) || (int) $response->json('expires_in') < 1) {
            throw new RuntimeException('YouTube authorization failed. Reconnect YouTube if access expired.');
        }
        return $response->json();
    }

    private function accessToken(YoutubeConnection $connection): string
    {
        if ($connection->expires_at->gt(now()->addMinute())) {
            return $connection->access_token;
        }
        $data = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
        $connection->update([
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? $connection->refresh_token,
            'expires_at' => now()->addSeconds((int) $data['expires_in']),
        ]);
        return $connection->access_token;
    }

    private function get(string $resource, array $parameters, string $token): array
    {
        $response = Http::acceptJson()->withToken($token)->timeout(12)
            ->get('https://www.googleapis.com/youtube/v3/'.$resource, $parameters);
        if (!$response->successful() || !is_array($response->json('items'))) {
            throw new RuntimeException('YouTube could not read this playlist. Check the connection and try again.');
        }
        return $response->json();
    }

    private function pages(string $resource, array $parameters, string $token): iterable
    {
        $page = null;
        do {
            $data = $this->get($resource, $parameters + ['maxResults' => 50] + ($page ? ['pageToken' => $page] : []), $token);
            yield from $data['items'];
            $page = $data['nextPageToken'] ?? null;
        } while ($page);
    }

    public function playlists(YoutubeConnection $connection): array
    {
        $result = [];
        foreach ($this->pages('playlists', ['part' => 'snippet,status', 'mine' => 'true'], $this->accessToken($connection)) as $item) {
            if (($item['status']['privacyStatus'] ?? '') === 'private' && filled($item['id'] ?? null)
                && !in_array($item['id'], ['WL', 'HL'], true)) {
                $result[$item['id']] = $item['snippet']['title'] ?? 'Untitled playlist';
            }
        }
        return $result;
    }

    public function selectPlaylist(YoutubeConnection $connection, string $playlistId): void
    {
        $playlists = $this->playlists($connection);
        if (!array_key_exists($playlistId, $playlists)) {
            throw new RuntimeException('Choose one of your private YouTube playlists.');
        }
        $connection->update(['playlist_id' => $playlistId, 'playlist_title' => Str::limit($playlists[$playlistId], 250, ''), 'last_synced_at' => null]);
    }

    public function sync(YoutubeConnection $connection): int
    {
        if (blank($connection->playlist_id) || in_array($connection->playlist_id, ['WL', 'HL'], true)) {
            throw new RuntimeException('Choose a private playlist before importing.');
        }
        $playlist = $connection->playlist_id;
        $token = $this->accessToken($connection);
        $ids = [];
        foreach ($this->pages('playlistItems', ['part' => 'contentDetails', 'playlistId' => $playlist], $token) as $item) {
            $id = $item['contentDetails']['videoId'] ?? '';
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
                $ids[$id] = $id;
            }
        }
        $videos = [];
        foreach (array_chunk(array_values($ids), 50) as $chunk) {
            foreach ($this->get('videos', ['part' => 'snippet,contentDetails,status', 'id' => implode(',', $chunk)], $token)['items'] as $item) {
                $id = $item['id'] ?? '';
                $duration = $item['contentDetails']['duration'] ?? null;
                if (!isset($ids[$id]) || !is_string($duration)) continue;
                try {
                    $start = new DateTimeImmutable('@0');
                    $seconds = $start->add(new DateInterval($duration))->getTimestamp();
                } catch (\Exception) {
                    continue;
                }
                if ($seconds < 1) continue;
                $videos[] = [
                    'youtube_video_id' => $id,
                    'title' => Str::limit((string) ($item['snippet']['title'] ?? 'YouTube video'), 250, ''),
                    'thumbnail_url' => 'https://i.ytimg.com/vi/'.$id.'/mqdefault.jpg',
                    'duration_seconds' => $seconds,
                    'made_for_kids' => is_bool($item['status']['madeForKids'] ?? null) ? $item['status']['madeForKids'] : null,
                    'embeddable' => ($item['status']['embeddable'] ?? null) === true,
                ];
            }
        }

        return DB::transaction(function () use ($connection, $playlist, $videos): int {
            $current = YoutubeConnection::query()->lockForUpdate()->find($connection->id);
            if (!$current || $current->playlist_id !== $playlist) return 0;
            $added = 0;
            foreach ($videos as $video) {
                $id = $video['youtube_video_id'];
                unset($video['youtube_video_id']);
                $saved = YoutubeVideo::query()->updateOrCreate(['user_id' => $current->user_id, 'youtube_video_id' => $id], $video);
                $added += (int) $saved->wasRecentlyCreated;
            }
            $current->update(['last_synced_at' => now()]);
            return $added;
        });
    }

    public function disconnect(YoutubeConnection $connection): void
    {
        $token = $connection->refresh_token;
        DB::transaction(function () use ($connection): void {
            $connection->delete();
            YoutubeVideo::query()->where('user_id', $connection->user_id)->delete();
        });
        try {
            Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
        } catch (\Exception) {
            // Sever local access regardless of Google's availability.
        }
    }
}
