<?php

namespace App\Ai\Tools;

use App\Actions\PlanYoutubeStudy;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetYoutubeStudyPlan implements Tool
{
    public function __construct(private readonly User $user) {}

    public function description(): Stringable|string
    {
        return 'Read the owner’s StudyDesk video-study subject priorities and upcoming reserved study times, not YouTube watch history or video contents.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($this->user->isBlocked()) {
            return 'No video study plan is available.';
        }

        $planner = app(PlanYoutubeStudy::class);
        $priorities = $planner->rank($this->user)
            ->filter(fn (array $entry) => $entry['video']->subject?->user_id === $this->user->id)
            ->unique(fn (array $entry) => $entry['video']->subject_id)->take(8)
            ->map(fn (array $entry) => [
                'subject' => $entry['video']->subject->name,
                'reason' => $entry['reason'],
            ])->values();

        $blocks = YoutubeStudyBlock::query()->where('user_id', $this->user->id)
            ->whereNull('completed_at')->where('starts_at', '>=', now())->orderBy('starts_at')->limit(12)
            ->with('video.subject')->get()->map(fn (YoutubeStudyBlock $block) => [
                'starts_at' => $block->starts_at->toIso8601String(),
                'ends_at' => $block->ends_at->toIso8601String(),
                'subject' => $block->video?->subject?->user_id === $this->user->id ? $block->video->subject->name : null,
            ]);

        return json_encode([
            'priority_subjects' => $priorities,
            'reserved_study_times' => $blocks,
            'timezone' => config('app.timezone'),
            'manage_in' => 'Planning → YouTube Study Queue',
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
