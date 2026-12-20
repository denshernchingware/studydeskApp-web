<?php

namespace App\Actions\Telegram;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\StudyTask;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BuildDailyTaskSchedule
{
    // Six bounded sections and the heading fit in one Telegram message.
    private const SECTION_LIMIT = 610;

    public function build(User $user, CarbonImmutable $day): string
    {
        $today = $day->setTimezone((string) config('app.timezone'))->startOfDay();
        $tomorrow = $today->addDay();
        $tasks = $user->studyTasks()->open()->byPriority();
        $videos = YoutubeStudyBlock::query()
            ->where('user_id', $user->id)->whereNull('completed_at')
            ->whereHas('video', fn (Builder $video) => $video->where('user_id', $user->id))
            ->with('video')->orderBy('starts_at')->orderBy('id');
        $todayVideos = (clone $videos)->where('ends_at', '>', $today)->where('starts_at', '<', $tomorrow);
        // A block that started yesterday but still runs today is not overdue yet.
        $overdueVideos = (clone $videos)->where('starts_at', '<', $today)->where('ends_at', '<=', $today);
        $semester = $user->semesters()->find($user->active_semester_id);
        $subjectOwner = fn (Builder $subject) => $subject
            ->where('user_id', $user->id)->where('semester_id', $semester?->id);
        $isAbsent = fn (Builder $record) => $record
            ->where('user_id', $user->id)->where('status', AttendanceStatus::Absent->value);

        $classes = null;
        $absences = null;
        if ($semester !== null) {
            $inSemester = $today->toDateString() >= $semester->starts_on->toDateString()
                && ($semester->ends_on === null || $today->toDateString() <= $semester->ends_on->toDateString());

            if ($inSemester) {
                $classes = $user->timetableSlots()->scheduledOn($today)
                    ->whereHas('subject', $subjectOwner)
                    ->whereDoesntHave('attendanceRecords', fn (Builder $record) => $isAbsent($record)
                        ->whereDate('session_date', $today->toDateString()))
                    ->with('subject')->orderBy('start_time')->orderBy('id');
            }

            $absences = $user->attendanceRecords()
                ->where('status', AttendanceStatus::Absent->value)
                ->whereDate('session_date', '<=', $today->toDateString())
                ->whereDate('session_date', '>=', $semester->starts_on->toDateString())
                ->when($semester->ends_on, fn ($records, $end) => $records
                    ->whereDate('session_date', '<=', $end->toDateString()))
                ->whereHas('timetableSlot', fn (Builder $slot) => $slot
                    ->where('user_id', $user->id)->whereHas('subject', $subjectOwner))
                ->with('timetableSlot.subject')->orderByDesc('session_date')
                ->orderBy(TimetableSlot::query()->select('start_time')
                    ->whereColumn('timetable_slots.id', 'attendance_records.timetable_slot_id'))
                ->orderBy('id');
        }

        return implode("\n\n", [
            'Schedule for today · '.$today->format('D j M Y'),
            $this->section('Tasks to do today', (clone $tasks)->where('due_at', '>=', $today)->where('due_at', '<', $tomorrow),
                fn (StudyTask $task) => $this->task($task, $today, false)),
            $this->section('Overdue tasks', (clone $tasks)->where('due_at', '<', $today),
                fn (StudyTask $task) => $this->task($task, $today, true)),
            $this->section('Videos to watch today', $todayVideos,
                fn (YoutubeStudyBlock $block) => $this->video($block, $today, false)),
            $this->section('Overdue videos', $overdueVideos,
                fn (YoutubeStudyBlock $block) => $this->video($block, $today, true)),
            $this->section('Subjects to study', $classes,
                fn (TimetableSlot $slot) => $this->subject($slot)),
            $this->section('Overdue subjects (marked absent)', $absences,
                fn (AttendanceRecord $record) => $this->dateLabel($record->session_date, $today).', '.$this->subject($record->timetableSlot)),
        ]);
    }

    private function section(string $heading, Builder|HasMany|null $query, Closure $format): string
    {
        $lines = [$heading.':'];
        $count = $query === null ? 0 : (clone $query)->count();
        if ($count === 0) {
            return $lines[0]."\nNone.";
        }

        $units = $this->utf16Length($lines[0]);
        $shown = 0;
        foreach ($query->limit(60)->get() as $entry) {
            $line = ($shown + 1).'. '.$format($entry);
            $nextUnits = $units + 1 + $this->utf16Length($line);
            if ($nextUnits > self::SECTION_LIMIT) {
                break;
            }
            $lines[] = $line;
            $units = $nextUnits;
            $shown++;
        }

        if ($shown < $count) {
            $lines[] = sprintf('+ %d more not shown', $count - $shown);
        }

        return implode("\n", $lines);
    }

    private function task(StudyTask $task, CarbonImmutable $today, bool $overdue): string
    {
        if ($task->catch_up_minutes !== null) {
            return sprintf('%s–%s: %s', $this->timeLabel($task->due_at, $today, $overdue),
                $task->due_at->addMinutes($task->catch_up_minutes)->format('H:i'), $this->clean($task->title, 'Catch-up block'));
        }

        return sprintf('%s: %s (%s)', $this->timeLabel($task->due_at, $today, $overdue),
            $this->clean($task->title, 'Untitled task'), $task->priority->label());
    }

    private function video(YoutubeStudyBlock $block, CarbonImmutable $today, bool $overdue): string
    {
        $start = $block->starts_at->setTimezone($today->timezone);
        $end = $block->ends_at->setTimezone($today->timezone);

        return sprintf('%s–%s: %s', $this->timeLabel($start, $today, $overdue || ! $start->isSameDay($today)),
            $this->timeLabel($end, $today, ! $end->isSameDay($start)),
            $this->clean($block->video->title, 'Untitled video'));
    }

    private function subject(TimetableSlot $slot): string
    {
        return sprintf('%s–%s: %s', substr($slot->start_time, 0, 5), substr($slot->end_time, 0, 5),
            $this->clean($slot->subject->name, 'Untitled subject'));
    }

    private function dateLabel(CarbonInterface $date, CarbonImmutable $today): string
    {
        return $date->format($date->year === $today->year ? 'j M' : 'j M Y');
    }

    private function timeLabel(CarbonInterface $time, CarbonImmutable $today, bool $includeDate): string
    {
        $time = $time->copy()->setTimezone($today->timezone);

        return ($includeDate ? $this->dateLabel($time, $today).', ' : '').$time->format('H:i');
    }

    private function clean(string $text, string $fallback): string
    {
        $text = Str::squish(preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text) ?? '');

        return Str::limit($text === '' ? $fallback : $text, 110, '…');
    }

    private function utf16Length(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
