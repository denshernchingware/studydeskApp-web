<?php

namespace App\Actions;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use App\Models\YoutubeVideo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanYoutubeStudy
{
    public function __construct(private readonly BuildStudyCalendar $calendar) {}

    public function rank(User $user): Collection
    {
        $examDates = $user->subjects()->pluck('exam_on', 'id');
        $quizzes = QuizAttempt::query()->where('user_id', $user->id)->whereNotNull('submitted_at')
            ->latest('submitted_at')->limit(100)->get()->unique('subject_id')->keyBy('subject_id');
        $absences = AttendanceRecord::query()->where('attendance_records.user_id', $user->id)
            ->join('timetable_slots', 'attendance_records.timetable_slot_id', '=', 'timetable_slots.id')
            ->where('timetable_slots.user_id', $user->id)->where('status', AttendanceStatus::Absent->value)
            ->whereDate('session_date', '>=', today()->subDays(30))
            ->groupBy('timetable_slots.subject_id')->selectRaw('timetable_slots.subject_id, count(*) as total')
            ->pluck('total', 'subject_id');
        $done = YoutubeStudyBlock::query()->where('user_id', $user->id)->whereNotNull('completed_at')
            ->groupBy('youtube_video_id')->selectRaw('youtube_video_id, max(end_second) as watched')
            ->pluck('watched', 'youtube_video_id');

        return YoutubeVideo::query()->where('user_id', $user->id)->with('subject')->get()
            ->filter(fn (YoutubeVideo $video): bool => $video->duration_seconds > ($done[$video->id] ?? 0))
            ->map(function (YoutubeVideo $video) use ($examDates, $quizzes, $absences): array {
                $subject = $video->subject_id;
                $reason = [];
                $score = 0;
                if (isset($examDates[$subject])) {
                    $days = (int) today()->diffInDays(CarbonImmutable::parse($examDates[$subject])->startOfDay(), false);
                    if ($days >= 0 && $days <= 30) {
                        $score += 45 - $days;
                        $reason[] = $days === 0 ? 'exam today' : "exam in $days day(s)";
                    }
                }
                if (($quiz = $quizzes->get($subject)) && count($quiz->questions ?? []) > 0) {
                    $missed = count($quiz->questions) - $quiz->score;
                    if ($missed > 0) {
                        $score += min(20, $missed * 4);
                        $reason[] = "$missed missed question(s) on your latest subject quiz";
                    }
                }
                if (($missed = $absences[$subject] ?? 0) > 0) {
                    $score += min(6, $missed);
                    $reason[] = "$missed recent missed class(es)";
                }

                return ['video' => $video, 'score' => $score, 'reason' => $reason ? implode('; ', $reason) : 'Saved in your study queue'];
            })->sortByDesc('score')->values();
    }

    public function suggest(User $user, YoutubeVideo $video, CarbonInterface $from, int $minutes = 15, int $days = 14): array
    {
        $this->checkOwner($user, $video);
        $minutes = max(5, min(120, $minutes));
        $remaining = min((int) $video->duration_seconds, max(0, $this->allocatedSeconds($video)));
        $result = [];
        // Treat midnight as a request for the first daytime slot. For an explicit
        // time, test only that day's selected start; never silently shift it.
        $from = CarbonImmutable::instance($from)->setTimezone(config('app.timezone'))->second(0);
        $anyDaytime = $from->format('H:i') === '00:00';
        $days = max(1, min(60, $days));
        $schedule = $this->calendar->forRange($user, $from->startOfDay(), $from->addDays($days)->startOfDay());
        $reserved = YoutubeStudyBlock::query()->where('user_id', $user->id)->whereNull('completed_at')
            ->where('starts_at', '<', $from->addDays($days + 1))
            ->where('ends_at', '>', $from->startOfDay())->get(['starts_at', 'ends_at']);
        for ($day = 0; $day < $days && $remaining < $video->duration_seconds; $day++) {
            $preferred = $from->addDays($day);
            if ($anyDaytime) {
                $preferred = $preferred->setHour(8);
            }
            $length = min($minutes * 60, $video->duration_seconds - $remaining);
            for ($offset = 0; $offset <= ($anyDaytime ? 840 : 0); $offset += 5) {
                $start = $preferred->addMinutes($offset);
                $end = $start->addSeconds($length);
                if ($start->isPast() || ($anyDaytime && $end->hour >= 22 && $end->format('H:i:s') !== '22:00:00') || ! $this->available($user, $start, $end, schedule: $schedule, reservations: $reserved)) {
                    continue;
                }
                $result[] = ['starts_at' => $start, 'ends_at' => $end, 'start_second' => $remaining, 'end_second' => $remaining + $length];
                $remaining += $length;
                break;
            }
        }
        return $result;
    }

    public function reserve(User $user, YoutubeVideo $video, array $blocks): Collection
    {
        $this->checkOwner($user, $video);

        return DB::transaction(function () use ($user, $video, $blocks): Collection {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if(count($blocks) > 60, 422);
            $next = $this->allocatedSeconds($video);
            $created = collect();
            foreach ($blocks as $block) {
                $start = CarbonImmutable::parse($block['starts_at'])->setTimezone(config('app.timezone'));
                $end = CarbonImmutable::parse($block['ends_at'])->setTimezone(config('app.timezone'));
                $finish = (int) $block['end_second'];
                if ($start->isPast() || (int) $block['start_second'] !== $next || $finish <= $next
                    || $finish > $video->duration_seconds || $end->getTimestamp() - $start->getTimestamp() !== $finish - $next
                    || ! $this->available($user, $start, $end)) {
                    $this->conflict();
                }
                $created->push(YoutubeStudyBlock::create([
                    'user_id' => $user->id, 'youtube_video_id' => $video->id,
                    'starts_at' => $start, 'ends_at' => $end, 'start_second' => $next, 'end_second' => $finish,
                ]));
                $next = $finish;
            }
            return $created;
        });
    }

    public function move(User $user, YoutubeStudyBlock $block, CarbonInterface $startsAt): void
    {
        $this->checkOwner($user, $block);
        DB::transaction(function () use ($user, $block, $startsAt): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $block->refresh();
            $start = CarbonImmutable::instance($startsAt)->setTimezone(config('app.timezone'));
            $end = $start->addSeconds($block->ends_at->getTimestamp() - $block->starts_at->getTimestamp());
            if ($block->completed_at || $start->isPast() || ! $this->available($user, $start, $end, $block->id)) {
                $this->conflict();
            }
            $block->update(['starts_at' => $start, 'ends_at' => $end, 'reminded_at' => null]);
        });
    }

    public function complete(User $user, YoutubeStudyBlock $block): void
    {
        $this->checkOwner($user, $block);
        DB::transaction(function () use ($user, $block): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $block->refresh();
            if ($block->completed_at) {
                return;
            }
            $start = $this->resumeSecond($block);
            $goal = min((int) $block->video->duration_seconds, $start + $block->ends_at->getTimestamp() - $block->starts_at->getTimestamp());
            $block->update(['start_second' => $start, 'end_second' => $goal, 'completed_at' => now()]);
        });
    }

    public function resumeSecond(YoutubeStudyBlock $block): int
    {
        return (int) YoutubeStudyBlock::query()->where('user_id', $block->user_id)
            ->where('youtube_video_id', $block->youtube_video_id)->whereNotNull('completed_at')->max('end_second');
    }

    private function allocatedSeconds(YoutubeVideo $video): int
    {
        $blocks = YoutubeStudyBlock::query()->where('user_id', $video->user_id)->where('youtube_video_id', $video->id);
        $watched = (int) (clone $blocks)->whereNotNull('completed_at')->max('end_second');
        $reserved = $blocks->whereNull('completed_at')->where('ends_at', '>', now())->get()
            ->sum(fn (YoutubeStudyBlock $block): int => $block->ends_at->getTimestamp() - $block->starts_at->getTimestamp());

        return $watched + $reserved;
    }

    private function available(User $user, CarbonImmutable $start, CarbonImmutable $end, ?int $exclude = null, ?array $schedule = null, ?Collection $reservations = null): bool
    {
        if (! $start->isSameDay($end)) {
            return false;
        }
        $day = $start->startOfDay();
        $schedule ??= $this->calendar->forRange($user, $day, $day);
        foreach ($schedule[$day->toDateString()] ?? [] as $event) {
            if ($event['type'] === 'youtube') {
                continue; // The block query below handles reservations and moved-block exclusion.
            }
            if ($event['type'] === 'exam' || ($event['start'] && $event['end']
                && $start->format('H:i:s') < $event['end'].':00' && $end->format('H:i:s') > $event['start'].':00')) {
                return false;
            }
        }
        if ($reservations !== null) {
            return ! $reservations->contains(fn (YoutubeStudyBlock $block): bool => $block->starts_at->lt($end) && $block->ends_at->gt($start));
        }

        return ! YoutubeStudyBlock::query()->where('user_id', $user->id)->whereNull('completed_at')
            ->when($exclude !== null, fn ($query) => $query->whereKeyNot($exclude))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
    }

    private function checkOwner(User $user, YoutubeVideo|YoutubeStudyBlock $record): void
    {
        abort_unless((int) $record->user_id === (int) $user->id, 404);
    }

    private function conflict(): never
    {
        throw ValidationException::withMessages(['youtube' => 'That time or video progress has changed. Refresh the plan and choose an available slot.']);
    }
}
