<?php

namespace App\Console\Commands;

use App\Models\YoutubeConnection;
use App\Services\Youtube\YoutubeClient;
use Illuminate\Console\Command;
use Throwable;

class SyncYoutubePlaylists extends Command
{
    protected $signature = 'youtube:sync';
    protected $description = 'Import new videos from connected StudyDesk YouTube playlists';

    public function handle(YoutubeClient $client): int
    {
        if (!$client->configured()) return self::SUCCESS;
        $failures = 0;
        foreach (YoutubeConnection::query()->whereNotNull('playlist_id')->with('user')->lazyById() as $connection) {
            if (!$connection->user || $connection->user->isBlocked()) continue;
            try {
                $client->sync($connection);
            } catch (Throwable) {
                $failures++;
            }
        }
        if ($failures > 0) $this->warn("$failures YouTube connection(s) could not sync.");
        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
