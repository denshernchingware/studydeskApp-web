<?php

namespace App\Actions;

use App\Enums\AttendanceStatus;
use App\Enums\StudyTaskPriority;
use App\Models\Semester;
use App\Models\StudyTask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BuildStudyReplan
{
    public function __construct(
        private readonly BuildStudyCalendar $calendar,
        private readonly AttendanceStatistics $attendance,
    ) {}

    public function preview(User $user, Semester $semester, array $settings): array
    {
        $plan = $this->context($user, $semester, $settings);
        $remaining = array_column($plan['lessons'], 'remaining', 'id');
        $busy = $plan['busy'];
        $daily = [];
        $rows = [];

        for ($date = $plan['today']; $date->lte($plan['deadline']); $date = $date->addDay()) {
            $day = $date->toDateString();
            $cursor = $date->setTimeFromTimeString($settings['from']);
            $end = $date->setTimeFromTimeString($settings['to']);
            while ($cursor->addMinutes(5)->lte($end)) {
                if ($cursor->lt($plan['now'])) {
                    $cursor = $cursor->addMinutes(5);

                    continue;
                }

                $used = $daily[$day] ?? 0;
                if ($used >= (int) $settings['dailyMinutes']) {
                    break;
                }

                foreach ($plan['lessons'] as $lesson) {
                    $id = $lesson['id'];
                    if ($remaining[$id] <= 0 || $day > $lesson['deadline']) {
                        continue;
                    }
                    $duration = min((int) $settings['blockMinutes'], $remaining[$id], (int) $settings['dailyMinutes'] - $used);
                    $minutes = $duration;
                    for (; $minutes >= 5; $minutes -= 5) {
                        $finish = $cursor->addMinutes($minutes);
                        if ($finish->lte($end) && $this->available($busy[$day] ?? [], $cursor, $finish)) {
                            break;
                        }
                    }
                    if ($minutes < 5) {
                        continue;
                    }

                    $rows[] = ['id' => $id, 'subject' => $lesson['subject'], 'missed' => $lesson['missed'],
                        'deadline' => $lesson['deadline'], 'minutes' => $minutes, 'starts' => $cursor->format('Y-m-d\TH:i')];
                    $remaining[$id] -= $minutes;
                    $daily[$day] = $used + $minutes;
                    $cursor = $finish;

                    continue 2;
                }

                $cursor = $cursor->addMinutes(5);
            }
        }

        return [
            'rows' => $rows,
            'shortfall' => array_sum($remaining),
            'lessons' => count($plan['lessons']),
            'attendance' => $this->attendanceTargets($user, $semester, $plan, (int) $settings['target']),
        ];
    }

    public function approve(User $user, Semester $semester, array $settings, array $rows, array $starts): int
    {
        abort_if($rows === [], 422);

        return DB::transaction(function () use ($user, $semester, $settings, $rows, $starts): int {
            $owner = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($owner->isBlocked(), 403);
            $semester = $owner->semesters()->findOrFail($semester->id);
            $plan = $this->context($owner, $semester, $settings);
            $lessons = array_column($plan['lessons'], null, 'id');
            $daily = $used = $tasks = [];
            $busy = $plan['busy'];

            foreach ($rows as $i => $row) {
                $lesson = $lessons[$row['id']] ?? null;
                if ($lesson === null) {
                    $this->conflict($i, 'This absence changed. Generate a fresh preview.');
                }
                $start = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $starts[$i], config('app.timezone'));
                $end = $start->addMinutes($row['minutes']);
                $day = $start->toDateString();
                $used[$lesson['id']] = ($used[$lesson['id']] ?? 0) + $row['minutes'];
                $daily[$day] = ($daily[$day] ?? 0) + $row['minutes'];
                if ($start->lt($plan['now']) || $day > $lesson['deadline'] || ! $start->isSameDay($end)
                    || $start->format('H:i') < $settings['from'] || $end->format('H:i') > $settings['to']) {
                    $this->conflict($i, 'Keep this block in the future, within your study hours and before its deadline.');
                }
                if ($used[$lesson['id']] > $lesson['remaining']) {
                    $this->conflict($i, 'Some of this lesson has already been completed. Generate a fresh preview.');
                }
                if ($daily[$day] > (int) $settings['dailyMinutes']) {
                    $this->conflict($i, 'This day exceeds your study time limit.');
                }
                if (! $this->available($busy[$day] ?? [], $start, $end)) {
                    $this->conflict($i, 'This block overlaps a class, exam, video, or another study block.');
                }
                $busy[$day][] = [$start, $end];
                $tasks[] = [
                    'title' => Str::limit('Catch up: '.$lesson['subject'], 105, '...').' ('.$lesson['missed'].')',
                    'due_at' => $start,
                    'priority' => StudyTaskPriority::ImportantUrgent,
                    'catch_up_attendance_id' => $lesson['id'],
                    'catch_up_minutes' => $row['minutes'],
                ];
            }

            $this->semesterTasks($owner, $semester)->whereNull('completed_at')->delete();
            $owner->studyTasks()->createMany($tasks);

            return count($tasks);
        });
    }

    private function context(User $user, Semester $semester, array $settings): array
    {
        abort_unless((int) $semester->user_id === (int) $user->id && ! $user->isBlocked(), 403);
        $timezone = config('app.timezone');
        $now = CarbonImmutable::now($timezone);
        $today = $now->startOfDay();
        $deadline = CarbonImmutable::parse($settings['deadline'], $timezone);
        $user->loadMissing('timetableModeChanges');
        $marks = $user->attendanceRecords()->where('status', AttendanceStatus::Absent->value)
            ->whereDate('session_date', '>=', $semester->starts_on->toDateString())
            ->whereDate('session_date', '>=', $user->study_start_date->toDateString())
            ->whereDate('session_date', '<=', min($today->toDateString(), $semester->ends_on->toDateString()))
            ->whereHas('timetableSlot', fn (Builder $slot) => $slot->where('user_id', $user->id)
                ->whereHas('subject', fn (Builder $subject) => $subject->where('user_id', $user->id)->where('semester_id', $semester->id)))
            ->with('timetableSlot.subject')->orderBy('session_date')->orderBy('id')->get();

        $completed = $this->semesterTasks($user, $semester)->whereNotNull('completed_at')
            ->get(['catch_up_attendance_id', 'catch_up_minutes'])->groupBy('catch_up_attendance_id');
        $lessons = [];
        foreach ($marks as $mark) {
            $slot = $mark->timetableSlot;
            $subject = $slot->subject;
            $missed = CarbonImmutable::parse($mark->session_date->toDateString(), $timezone);
            if (! $slot->occursOn($missed, $user) || $missed->setTimeFromTimeString($slot->start_time)->gt($now)) {
                continue;
            }
            $remaining = (int) $settings['lessonMinutes'] - (int) ($completed->get($mark->id)?->sum('catch_up_minutes') ?? 0);
            if ($remaining <= 0) {
                continue;
            }
            $cutoff = $subject->exam_on === null ? $deadline->toDateString() : min($deadline->toDateString(), $subject->exam_on->copy()->subDay()->toDateString());
            $lessons[] = ['id' => $mark->id, 'subject' => $subject->name, 'deadline' => $cutoff,
                'missed' => $missed->toDateString(), 'remaining' => $remaining];
        }
        usort($lessons, fn (array $a, array $b): int => [$a['deadline'], $a['missed'], $a['id']] <=> [$b['deadline'], $b['missed'], $b['id']]);

        $busy = [];
        foreach ($this->calendar->forRange($user, $today, $deadline, $semester->id) as $day => $events) {
            $date = CarbonImmutable::parse($day, $timezone);
            foreach ($events as $event) {
                $busy[$day][] = $event['start'] === null
                    ? [$date, $date->addDay()]
                    : [$date->setTimeFromTimeString($event['start']), $date->setTimeFromTimeString($event['end'])];
            }
        }

        return compact('now', 'today', 'deadline', 'busy', 'lessons');
    }

    private function attendanceTargets(User $user, Semester $semester, array $plan, int $target): array
    {
        $last = $plan['deadline']->min(CarbonImmutable::parse($semester->ends_on->toDateString(), config('app.timezone')));
        $first = $plan['today']->max(CarbonImmutable::parse($semester->starts_on->toDateString(), config('app.timezone')))
            ->max(CarbonImmutable::parse($user->study_start_date->toDateString(), config('app.timezone')));
        $slots = $user->timetableSlots()->whereHas('subject', fn (Builder $subject) => $subject->where('user_id', $user->id)->where('semester_id', $semester->id))
            ->orderBy('start_time')->get()->groupBy('weekday');
        $future = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            foreach ($slots->get($day->dayOfWeek, []) as $slot) {
                $time = $day->setTimeFromTimeString($slot->start_time);
                if ($time->gt($plan['now']) && $slot->occursOn($day, $user)) {
                    $future[$slot->subject_id][] = $time;
                }
            }
        }

        $results = [];
        foreach ($this->attendance->forSemester($user, $semester) as $summary) {
            $subject = $summary['subject'];
            $expected = $summary['expected_sessions'];
            $present = $summary['present'];
            $upcoming = $future[$subject->id] ?? [];
            $count = count($upcoming);
            $required = $expected + $count === 0 ? null : max(0, (int) ceil(($target * ($expected + $count)) / 100) - $present);
            $max = $expected + $count === 0 ? null : 100 * ($present + $count) / ($expected + $count);
            $results[] = ['subject' => $subject->name, 'present' => $present, 'expected' => $expected, 'future' => $count,
                'required' => $required, 'reachable' => $required !== null && $required <= $count, 'max' => $max,
                'target' => $target, 'through' => $last->toDateString()];
        }

        return $results;
    }

    private function available(array $ranges, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        foreach ($ranges as [$busyStart, $busyEnd]) {
            if ($start->lt($busyEnd) && $end->gt($busyStart)) {
                return false;
            }
        }

        return true;
    }

    private function semesterTasks(User $user, Semester $semester): Builder
    {
        return StudyTask::query()->where('user_id', $user->id)
            ->whereHas('catchUpAttendance.timetableSlot.subject', fn (Builder $subject) => $subject->where('user_id', $user->id)->where('semester_id', $semester->id));
    }

    private function conflict(int $index, string $message): never
    {
        throw ValidationException::withMessages(['starts.'.$index => $message]);
    }
}
