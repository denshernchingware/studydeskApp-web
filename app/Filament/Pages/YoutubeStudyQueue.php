<?php

namespace App\Filament\Pages;

use App\Actions\PlanYoutubeStudy;
use App\Models\User;
use App\Models\YoutubeConnection;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use App\Services\Youtube\YoutubeClient;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Throwable;

class YoutubeStudyQueue extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Planning';

    protected static ?string $navigationLabel = 'YouTube Study Queue';

    protected static ?string $title = 'YouTube Study Queue';

    protected static ?string $slug = 'youtube-study-queue';

    protected static ?int $navigationSort = 55;

    protected string $view = 'filament.pages.youtube-study-queue';

    public string $playlistId = '';

    public int $minutes = 15;

    public string $startDate = '';

    public string $preferredTime = '';

    public string $moveTo = '';

    #[Locked]
    public ?int $movingBlock = null;

    #[Locked]
    public ?int $playingVideo = null;

    #[Locked]
    public int $playSecond = 0;

    #[Locked]
    public ?int $planningVideo = null;

    #[Locked]
    public array $proposedBlocks = [];

    public array $proposedStartTimes = [];

    #[Locked]
    public array $playlistOptions = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && ! $user->isBlocked();
    }

    public function mount(): void
    {
        $this->startDate = today()->toDateString();
        $this->playlistId = $this->connection()?->playlist_id ?? '';
    }

    public function markQueueGuideRead(): void
    {
        $user = $this->owner();
        User::query()->whereKey($user->getKey())
            ->whereNull('youtube_study_queue_guide_read_at')
            ->update(['youtube_study_queue_guide_read_at' => now()]);

        $user->refresh();

        $this->dispatch('close-modal', id: 'youtube-study-queue-guide');
    }

    public function loadPlaylists(YoutubeClient $client): void
    {
        $connection = $this->connection();
        abort_unless($connection !== null, 403);

        $this->runYouTube(function () use ($client, $connection): void {
            $this->playlistOptions = $client->playlists($connection);
            if ($this->playlistOptions === []) {
                Notification::make()->title('No private playlists found')->body('Create a private playlist in YouTube, save a video to it, then try again.')->warning()->send();
            }
        });
    }

    public function savePlaylist(YoutubeClient $client): void
    {
        $connection = $this->connection();
        abort_unless($connection !== null, 403);
        $validated = $this->validate(['playlistId' => ['required', 'string', 'max:150']]);

        $this->runYouTube(function () use ($client, $connection, $validated): void {
            $client->selectPlaylist($connection, $validated['playlistId']);
            $this->notice($client->sync($connection->fresh()).' new videos added.');
            $this->playlistOptions = [];
        });
    }

    public function sync(YoutubeClient $client): void
    {
        $connection = $this->connection();
        abort_unless($connection?->playlist_id, 403);

        $this->runYouTube(fn () => $this->notice($client->sync($connection).' new videos added.'));
    }

    public function assignSubject(int $videoId, string $subjectId): void
    {
        $video = $this->video($videoId);
        $subject = $subjectId === '' ? null : $this->owner()->subjects()->findOrFail($subjectId);
        $video->forceFill(['subject_id' => $subject?->id])->save();
        $this->clearPlan();
    }

    public function previewPlan(int $videoId, PlanYoutubeStudy $planner): void
    {
        $input = $this->validate([
            'minutes' => ['required', 'integer', 'min:5', 'max:120'],
            'startDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(90)->toDateString()],
            'preferredTime' => ['nullable', 'date_format:H:i'],
        ]);
        $video = $this->video($videoId);
        $from = CarbonImmutable::parse($input['startDate'].' '.($input['preferredTime'] ?: '00:00'), config('app.timezone'));
        $this->planningVideo = $video->id;
        $this->proposedBlocks = array_map(static fn (array $block): array => [
            'starts_at' => CarbonImmutable::parse($block['starts_at'])->toIso8601String(),
            'ends_at' => CarbonImmutable::parse($block['ends_at'])->toIso8601String(),
            'start_second' => $block['start_second'],
            'end_second' => $block['end_second'],
        ], $planner->suggest($this->owner(), $video, $from, (int) $input['minutes'], 30));
        $this->proposedStartTimes = array_map(
            static fn (array $block): string => CarbonImmutable::parse($block['starts_at'])
                ->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i'),
            $this->proposedBlocks,
        );
        $this->resetValidation();

        if ($this->proposedBlocks === []) {
            Notification::make()->title('No new slots to add')->body('This video may already be fully planned. Try a different date or block length.')->warning()->send();
        }
    }

    public function clearPlan(): void
    {
        $this->planningVideo = null;
        $this->proposedBlocks = [];
        $this->proposedStartTimes = [];
        $this->resetValidation();
    }

    public function reservePlan(PlanYoutubeStudy $planner): void
    {
        abort_unless($this->planningVideo !== null && $this->proposedBlocks !== [], 422);
        $rules = ['proposedStartTimes' => ['required', 'array', 'size:'.count($this->proposedBlocks)]];
        foreach (array_keys($this->proposedBlocks) as $index) {
            $rules["proposedStartTimes.$index"] = ['required', 'date_format:Y-m-d\TH:i'];
        }
        $this->resetValidation();
        $input = $this->validate($rules, [
            'proposedStartTimes.*.required' => 'Choose a date and start time for this block.',
            'proposedStartTimes.*.date_format' => 'Enter a valid date and start time for this block.',
        ]);
        $blocks = [];
        $previousEnd = null;
        foreach ($this->proposedBlocks as $index => $block) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $input['proposedStartTimes'][$index], config('app.timezone'));
            $end = $start->addSeconds($block['end_second'] - $block['start_second']);
            $field = "proposedStartTimes.$index";
            if ($start->isPast() || ! $start->isSameDay($end)) {
                throw ValidationException::withMessages([$field => 'Choose a future time that lets the whole block finish on the same day.']);
            }
            if ($previousEnd !== null && $start->lt($previousEnd)) {
                throw ValidationException::withMessages([$field => 'Start this block after the previous one finishes, so the video stays in order.']);
            }
            $previousEnd = $end;
            $block['starts_at'] = $start->toIso8601String();
            $block['ends_at'] = $end->toIso8601String();
            $blocks[] = $block;
        }
        $planner->reserve($this->owner(), $this->video($this->planningVideo), $blocks);
        $this->clearPlan();
        $this->notice('Study blocks added to Calendar.');
    }

    public function completeBlock(int $id, PlanYoutubeStudy $planner): void
    {
        $planner->complete($this->owner(), $this->block($id));
        $this->notice('Study block marked done.');
    }

    public function startMove(int $id): void
    {
        $block = $this->block($id);
        $this->movingBlock = $block->id;
        $this->moveTo = $block->starts_at->format('Y-m-d\TH:i');
    }

    public function cancelMove(): void
    {
        $this->movingBlock = null;
        $this->moveTo = '';
    }

    public function moveBlock(PlanYoutubeStudy $planner): void
    {
        abort_unless($this->movingBlock !== null, 422);
        $input = $this->validate(['moveTo' => ['required', 'date_format:Y-m-d\TH:i']]);
        $planner->move($this->owner(), $this->block($this->movingBlock), CarbonImmutable::parse($input['moveTo'], config('app.timezone')));
        $this->cancelMove();
        $this->notice('Study block moved. Its pending Telegram reminder moves with it.');
    }

    public function play(int $videoId, ?int $blockId, PlanYoutubeStudy $planner): void
    {
        $video = $this->video($videoId);
        $block = $blockId === null ? null : $this->block($blockId);
        abort_if($block && $block->youtube_video_id !== $video->id, 404);
        $this->playSecond = $block ? $planner->resumeSecond($block) : 0;
        $this->playingVideo = $video->id;
    }

    public function closePlayer(): void
    {
        $this->playingVideo = null;
        $this->playSecond = 0;
    }

    protected function getViewData(): array
    {
        $user = $this->owner();
        $planner = app(PlanYoutubeStudy::class);
        $videos = $planner->rank($user);
        $blocks = YoutubeStudyBlock::query()->where('user_id', $user->id)->with('video')
            ->orderBy('starts_at')->get()->filter(fn (YoutubeStudyBlock $block) => $block->video?->user_id === $user->id);
        $playing = $this->playingVideo === null ? null : YoutubeVideo::query()->where('user_id', $user->id)->find($this->playingVideo);

        return [
            'connection' => $this->connection(),
            'subjects' => $user->subjects()->orderBy('name')->get(['id', 'name']),
            'videos' => $videos,
            'finishedVideos' => YoutubeVideo::query()->where('user_id', $user->id)
                ->where('duration_seconds', '>', 0)
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('youtube_study_blocks')
                    ->where('youtube_study_blocks.user_id', $user->id)
                    ->whereColumn('youtube_study_blocks.youtube_video_id', 'youtube_videos.id')
                    ->whereNotNull('youtube_study_blocks.completed_at')
                    ->whereColumn('youtube_study_blocks.end_second', '>=', 'youtube_videos.duration_seconds'))
                ->orderBy('title')->get(),
            'pendingBlocks' => $blocks->whereNull('completed_at')->values(),
            'doneBlocks' => $blocks->whereNotNull('completed_at')->reverse()->take(20)->values(),
            'playing' => $playing,
            'showQueueGuide' => $user->youtube_study_queue_guide_read_at === null,
        ];
    }

    private function owner(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && ! $user->isBlocked(), 403);

        return $user;
    }

    private function connection(): ?YoutubeConnection
    {
        return YoutubeConnection::query()->where('user_id', $this->owner()->id)->first();
    }

    private function video(int $id): YoutubeVideo
    {
        return YoutubeVideo::query()->where('user_id', $this->owner()->id)->findOrFail($id);
    }

    private function block(int $id): YoutubeStudyBlock
    {
        return YoutubeStudyBlock::query()->where('user_id', $this->owner()->id)->findOrFail($id);
    }

    private function runYouTube(callable $callback): void
    {
        try {
            $callback();
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable) {
            Notification::make()->title('Could not connect to YouTube')->body('Try again or reconnect your Google account.')->danger()->send();
        }
    }

    private function notice(string $title): void
    {
        Notification::make()->title($title)->success()->send();
    }
}
