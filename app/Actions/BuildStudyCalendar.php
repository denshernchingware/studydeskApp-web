<?php

namespace App\Actions;

use App\Models\StudyTask;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class BuildStudyCalendar
{
    /** @return array<string, list<array{type: string, name: string, note: string|null, start: string|null, end: string|null}>> */
    public function forRange(User $user, CarbonImmutable $start, CarbonImmutable $end, ?int $excludeOpenCatchUpSemester = null): array
    {
        $user->loadMissing('timetableModeChanges');
        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        $slotsByDay = TimetableSlot::query()
            ->where('timetable_slots.user_id', $user->id)
            ->whereHas('subject', fn (Builder $query): Builder => $query->where('user_id', $user->id)
                ->whereHas('semester', fn (Builder $semester): Builder => $semester->where('user_id', $user->id)
                    ->whereDate('starts_on', '<=', $endDate)->whereDate('ends_on', '>=', $startDate)))
            ->whereDate('effective_from', '<=', $endDate)
            ->where(fn (Builder $query): Builder => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $startDate))
            ->with('subject.semester')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->groupBy('weekday');

        $examsByDate = $user->subjects()
            ->whereDate('exam_on', '>=', $startDate)->whereDate('exam_on', '<=', $endDate)
            ->orderBy('name')
            ->get(['id', 'name', 'exam_on'])
            ->groupBy(fn ($subject): string => $subject->exam_on->toDateString());

        $youtubeByDate = YoutubeStudyBlock::query()
            ->where('user_id', $user->id)
            ->whereBetween('starts_at', [$start->startOfDay(), $end->endOfDay()])
            ->whereHas('video', fn (Builder $query) => $query->where('user_id', $user->id))
            ->with('video')->orderBy('starts_at')->get()
            ->groupBy(fn (YoutubeStudyBlock $block): string => $block->starts_at->toDateString());

        $catchUps = $user->studyTasks()->whereNotNull('catch_up_attendance_id')
            ->whereBetween('due_at', [$start->startOfDay(), $end->endOfDay()])
            ->whereHas('catchUpAttendance', fn (Builder $record) => $record->where('user_id', $user->id)
                ->whereHas('timetableSlot.subject', fn (Builder $subject) => $subject->where('user_id', $user->id)))
            ->when($excludeOpenCatchUpSemester !== null, fn ($tasks) => $tasks->where(
                fn ($query) => $query->whereNotNull('completed_at')->orWhereDoesntHave(
                    'catchUpAttendance.timetableSlot.subject',
                    fn (Builder $subject) => $subject->where('semester_id', $excludeOpenCatchUpSemester),
                ),
            ))
            ->orderBy('due_at')->get()
            ->groupBy(fn (StudyTask $task): string => $task->due_at->toDateString());

        $days = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $events = [];

            foreach ($examsByDate->get($key, []) as $subject) {
                $events[] = ['type' => 'exam', 'name' => $subject->name, 'note' => 'No exam time set', 'start' => null, 'end' => null];
            }

            foreach ($slotsByDay->get($date->dayOfWeek, []) as $slot) {
                $semester = $slot->subject->semester;
                if ($key < $semester->starts_on->toDateString() || $key > $semester->ends_on->toDateString() || ! $slot->occursOn($date, $user)) {
                    continue;
                }

                $events[] = [
                    'type' => 'class', 'name' => $slot->subject->name, 'note' => $slot->label,
                    'start' => substr($slot->start_time, 0, 5), 'end' => substr($slot->end_time, 0, 5),
                ];
            }

            foreach ($youtubeByDate->get($key, []) as $block) {
                $events[] = [
                    'type' => 'youtube',
                    'name' => $block->video->title,
                    'note' => $block->completed_at ? 'Done' : 'Reserved video study block',
                    'start' => $block->starts_at->format('H:i:s'),
                    'end' => $block->ends_at->format('H:i:s'),
                ];
            }

            foreach ($catchUps->get($key, []) as $task) {
                $events[] = [
                    'type' => 'catch-up', 'name' => $task->title,
                    'note' => $task->completed_at ? 'Done' : 'Mark done in Task Manager',
                    'start' => $task->due_at->format('H:i'),
                    'end' => $task->due_at->addMinutes($task->catch_up_minutes)->format('H:i'),
                ];
            }

            $days[$key] = $events;
        }

        return $days;
    }
}
