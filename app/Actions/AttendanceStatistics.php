<?php

namespace App\Actions;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\Semester;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;

class AttendanceStatistics
{
    public function selectedSemester(User $user, mixed $semesterId): ?Semester
    {
        $selectedSemesterId = filled($semesterId) ? $semesterId : $user->active_semester_id;

        return is_numeric($selectedSemesterId)
            ? $user->semesters()->whereKey((int) $selectedSemesterId)->first()
            : null;
    }

    public function forSemester(User $user, Semester $semester): array
    {
        return $this->forPeriod($user, $semester,
            CarbonImmutable::parse($semester->starts_on->toDateString(), config('app.timezone')),
            CarbonImmutable::today(config('app.timezone')),
        );
    }

    public function forPeriod(User $user, Semester $semester, CarbonImmutable $from, CarbonImmutable $through, ?CarbonImmutable $asOf = null): array
    {
        return $this->summarize($user, $semester, $from, $through, $asOf)['subjects'];
    }

    public function totalsForSemester(User $user, Semester $semester): array
    {
        $summaries = $this->forSemester($user, $semester);
        $expected = array_sum(array_column($summaries, 'expected_sessions'));
        $present = array_sum(array_column($summaries, 'present'));

        return [
            'expected' => $expected,
            'present' => $present,
            'absent' => array_sum(array_column($summaries, 'absent')),
            'unmarked' => array_sum(array_column($summaries, 'unmarked_sessions')),
            'active_subjects' => count($summaries),
            'rate' => $expected === 0 ? null : ($present / $expected) * 100,
        ];
    }

    /** Expected sessions are timetable occurrences that have already started, in the selected period. */
    private function summarize(User $user, Semester $semester, CarbonImmutable $from, CarbonImmutable $through, ?CarbonImmutable $asOf = null): array
    {
        if ((int) $semester->user_id !== (int) $user->getKey()) {
            return ['subjects' => [], 'dates' => []];
        }

        $timezone = (string) config('app.timezone');
        $now = $asOf?->setTimezone($timezone) ?? CarbonImmutable::now($timezone);
        $start = $from->setTimezone($timezone)->startOfDay()
            ->max(CarbonImmutable::parse($semester->starts_on->toDateString(), $timezone))
            ->max(CarbonImmutable::parse($user->study_start_date->toDateString(), $timezone));
        $end = $through->setTimezone($timezone)->startOfDay()
            ->min(CarbonImmutable::parse($semester->ends_on->toDateString(), $timezone))
            ->min($now->startOfDay());

        $subjects = $user->subjects()->where('semester_id', $semester->getKey())->orderBy('name')
            ->with(['timetableSlots' => fn ($query) => $query->where('user_id', $user->getKey())
                ->whereDate('effective_from', '<=', $end->toDateString())
                ->where(fn ($slots) => $slots->whereNull('effective_until')->orWhereDate('effective_until', '>=', $start->toDateString()))])
            ->get();
        $slotIds = $subjects->flatMap(fn ($subject) => $subject->timetableSlots->modelKeys());
        $marks = $start->lte($end) && $slotIds->isNotEmpty()
            ? AttendanceRecord::query()->where('user_id', $user->getKey())->whereIn('timetable_slot_id', $slotIds)
                ->whereDate('session_date', '>=', $start->toDateString())
                ->whereDate('session_date', '<=', $end->toDateString())
                ->get(['timetable_slot_id', 'session_date', 'status'])
                ->keyBy(fn (AttendanceRecord $mark): string => $mark->timetable_slot_id.':'.$mark->session_date->toDateString())
            : collect();

        $dates = [];
        $summaries = [];
        foreach ($subjects as $subject) {
            $expected = $present = $absent = 0;
            foreach ($subject->timetableSlots as $slot) {
                $first = $start->max(CarbonImmutable::parse($slot->effective_from->toDateString(), $timezone));
                $last = $slot->effective_until === null
                    ? $end
                    : $end->min(CarbonImmutable::parse($slot->effective_until->toDateString(), $timezone));
                for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                    if (! $slot->occursOn($date, $user)) {
                        continue;
                    }
                    $day = $date->toDateString();
                    if ($date->isSameDay($now) && CarbonImmutable::parse($day.' '.$slot->start_time, $timezone)->gt($now)) {
                        continue;
                    }

                    $expected++;
                    $dates[$day] ??= ['expected' => 0, 'present' => 0, 'absent' => 0];
                    $dates[$day]['expected']++;
                    $status = $marks->get($slot->getKey().':'.$day)?->status;
                    if ($status === AttendanceStatus::Present) {
                        $present++;
                        $dates[$day]['present']++;
                    } elseif ($status === AttendanceStatus::Absent) {
                        $absent++;
                        $dates[$day]['absent']++;
                    }
                }
            }
            $summaries[] = [
                'subject' => $subject,
                'expected_sessions' => $expected,
                'present' => $present,
                'absent' => $absent,
                'marked_sessions' => $present + $absent,
                'unmarked_sessions' => $expected - $present - $absent,
                'rate' => $expected === 0 ? null : ($present / $expected) * 100,
            ];
        }

        return ['subjects' => $summaries, 'dates' => $dates];
    }

    /** @return array<int, array{slot: TimetableSlot, record: AttendanceRecord|null}> */
    public function todaySchedule(User $user, Semester $semester): array
    {
        $today = CarbonImmutable::today(config('app.timezone'));
        if ((int) $semester->user_id !== (int) $user->getKey()
            || $today->toDateString() < $semester->starts_on->toDateString()
            || $today->toDateString() > $semester->ends_on->toDateString()
            || $today->toDateString() < $user->study_start_date->toDateString()) {
            return [];
        }

        return TimetableSlot::query()
            ->with(['subject', 'attendanceRecords' => fn ($query) => $query
                ->where('user_id', $user->getKey())->whereDate('session_date', $today->toDateString())])
            ->where('user_id', $user->getKey())
            ->scheduledOn($today)
            ->whereHas('subject', fn ($query) => $query
                ->where('user_id', $user->getKey())->where('semester_id', $semester->getKey()))
            ->orderBy('start_time')
            ->get()
            ->map(fn (TimetableSlot $slot): array => ['slot' => $slot, 'record' => $slot->attendanceRecords->first()])
            ->all();
    }

    public function weeklyConsistency(User $user, Semester $semester): array
    {
        return $this->consistencyForPeriod($user, $semester, false);
    }

    public function monthlyConsistency(User $user, Semester $semester): array
    {
        return $this->consistencyForPeriod($user, $semester, true);
    }


    /** Build both dashboard charts from the same started-session counts. */
    public function dashboardOverview(User $user, Semester $semester, bool $monthly): array
    {
        $timezone = (string) config('app.timezone');
        $end = CarbonImmutable::today($timezone)->min(CarbonImmutable::parse($semester->ends_on->toDateString(), $timezone));
        $first = $monthly ? $end->startOfMonth() : $end->subDays(27);
        $visibleFrom = $monthly ? $first : $end->subDays(6);
        $counts = $this->summarize($user, $semester, $first, $end)['dates'];
        $daily = $weeks = [];
        $totals = ['expected' => 0, 'present' => 0, 'absent' => 0, 'unmarked' => 0];

        for ($day = $first, $index = 0; $day->lte($end); $day = $day->addDay(), $index++) {
            $date = $day->toDateString();
            $values = $counts[$date] ?? ['expected' => 0, 'present' => 0, 'absent' => 0];
            $values['unmarked'] = $values['expected'] - $values['present'] - $values['absent'];
            $week = $monthly ? $day->startOfWeek(\Carbon\CarbonInterface::MONDAY)->toDateString() : intdiv($index, 7);
            $weeks[$week] ??= ['label' => $day->format('j M'), 'present' => 0, 'expected' => 0];
            $weeks[$week]['present'] += $values['present'];
            $weeks[$week]['expected'] += $values['expected'];

            if ($day->gte($visibleFrom)) {
                $daily[] = $values + ['label' => $day->format('D j M'), 'short' => $monthly ? $day->format('j') : $day->format('D')];
                foreach ($totals as $key => $value) {
                    $totals[$key] += $values[$key];
                }
            }
        }

        $rate = static fn (array $row): ?float => $row['expected'] > 0
            ? round($row['present'] * 100 / $row['expected'], 1)
            : null;

        return [
            'dateRange' => $visibleFrom->format('j M').' – '.$end->format('j M Y'),
            'totals' => $totals + ['rate' => $rate($totals)],
            'daily' => $daily,
            'trend' => array_values(array_map(static fn (array $week): array => $week + ['rate' => $rate($week)], $weeks)),
        ];
    }

    private function consistencyForPeriod(User $user, Semester $semester, bool $monthly): array
    {
        $timezone = (string) config('app.timezone');
        $end = CarbonImmutable::today($timezone)->min(CarbonImmutable::parse($semester->ends_on->toDateString(), $timezone));
        $start = $monthly ? $end->startOfMonth() : $end->subDays(6);
        $totals = $this->summarize($user, $semester, $start, $end)['dates'];
        $dates = $labels = $expected = $present = $absent = [];

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $day = $date->toDateString();
            $dates[] = $day;
            $labels[] = $date->format($monthly ? 'M j' : 'D j');
            $expected[] = $totals[$day]['expected'] ?? 0;
            $present[] = $totals[$day]['present'] ?? 0;
            $absent[] = $totals[$day]['absent'] ?? 0;
        }

        return compact('dates', 'labels', 'expected', 'present', 'absent');
    }
}
