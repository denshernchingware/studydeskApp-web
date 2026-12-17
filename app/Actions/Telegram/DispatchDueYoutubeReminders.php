<?php

namespace App\Actions\Telegram;

use App\Actions\PlanYoutubeStudy;
use App\Models\TelegramAccount;
use App\Models\YoutubeStudyBlock;
use App\Services\Telegram\TelegramBotClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

final class DispatchDueYoutubeReminders
{
    public function __construct(private readonly TelegramBotClient $telegram, private readonly PlanYoutubeStudy $planner) {}

    /** @return array{sent: int, failed: int} */
    public function handle(CarbonInterface $moment): array
    {
        $results = ['sent' => 0, 'failed' => 0];

        YoutubeStudyBlock::query()
            ->whereNull('completed_at')->whereNull('reminded_at')
            ->where('starts_at', '<=', $moment)->where('ends_at', '>', $moment)
            ->whereHas('video', fn ($query) => $query->whereColumn('youtube_videos.user_id', 'youtube_study_blocks.user_id'))
            ->with('video')->chunkById(100, function ($blocks) use ($moment, &$results) {
                foreach ($blocks as $block) {
                    $account = TelegramAccount::query()->where('user_id', $block->user_id)
                        ->whereNotNull('linked_at')->whereNull('disabled_at')->where('reminders_enabled', true)
                        ->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->first();
                    $video = $block->video;
                    if (! $account || ! $video || ! preg_match('/^[A-Za-z0-9_-]{11}$/D', $video->youtube_video_id)) {
                        continue;
                    }

                    $start = $this->planner->resumeSecond($block);
                    $end = min((int) $video->duration_seconds, $start + $block->ends_at->getTimestamp() - $block->starts_at->getTimestamp());
                    if ($start < 0 || $end <= $start || $end > $video->duration_seconds) {
                        continue;
                    }

                    // Claim once before delivery. A timeout may mean Telegram already sent it:
                    // never send a duplicate blindly. A moved block clears its claim in the planner.
                    $claimed = YoutubeStudyBlock::query()->whereKey($block->getKey())
                        ->whereNull('completed_at')->whereNull('reminded_at')
                        ->where('starts_at', $block->getRawOriginal('starts_at'))
                        ->where('ends_at', $block->getRawOriginal('ends_at'))
                        ->update(['reminded_at' => $moment]);
                    if (! $claimed) {
                        continue;
                    }

                    $title = Str::limit(Str::squish($video->title), 200);
                    $link = sprintf('https://www.youtube.com/watch?v=%s&t=%ds', $video->youtube_video_id, $start);
                    try {
                        $this->telegram->sendMessage((string) $account->chat_id, sprintf(
                            "StudyDesk: %s\nWatch %s–%s\n%s", $title, $this->timestamp($start), $this->timestamp($end), $link,
                        ));
                        $results['sent']++;
                    } catch (RuntimeException) {
                        Log::warning('StudyDesk YouTube reminder could not be delivered.', ['block_id' => $block->getKey()]);
                        $results['failed']++;
                    }
                }
            });

        return $results;
    }

    private function timestamp(int $seconds): string
    {
        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
