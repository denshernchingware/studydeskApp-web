<?php

namespace App\Actions;

use App\Models\Semester;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Auth\Access\AuthorizationException;

class BuildExamStudyPlan
{
    public const REVISION_DAYS = 14;

    public function __construct(private readonly AttendanceStatistics $attendance, private readonly ManageSubjectSyllabus $syllabus) {}

    /**
     * Plan against the recorded timetable and the student's own workload estimates.
     *
     * @return array<string, mixed>
     */
    public function build(User $user, Semester $semester, string $startTime, int $dailyMinutes): array
    {
        if ((int) $semester->user_id !== (int) $user->getKey()) {
            throw new AuthorizationException;
        }

        $timezone = (string) config('app.timezone');
        $now = CarbonImmutable::now($timezone);
        $today = $now->startOfDay();
        $horizon = $today->addDays(365);
        $semesterStart = $semester->starts_on->toDateString();
        $semesterEnd = $semester->ends_on->toDateString();
        $examDays = [];
        $rows = [];
        $blocks = [];

        $statistics = $this->attendance->forSemester($user, $semester);
        (new Collection(array_column($statistics, 'subject')))->load('syllabusUnits.topics');

        foreach ($statistics as $stats) {
            /** @var Subject $subject */
            $subject = $stats['subject'];
            $exam = $subject->exam_on === null
                ? null
                : CarbonImmutable::parse($subject->exam_on->toDateString(), $timezone);
            $deadline = $exam?->subDays(self::REVISION_DAYS);
            $tracker = $this->syllabus->progress($subject);
            $pendingTopics = $tracker['pending'];
            $tracked = $tracker['total'] > 0;
            $topicMinutes = array_sum(array_column($pendingTopics, 'minutes'));
            $allEstimated = $tracked && ! in_array(null, array_column($pendingTopics, 'minutes'), true);
            $complete = $tracked ? $pendingTopics === [] : $subject->syllabus_completed;
            $remaining = match (true) {
                $complete => 0,
                $allEstimated => $topicMinutes,
                $subject->exam_remaining_minutes !== null => max($topicMinutes, $subject->exam_remaining_minutes),
                default => null,
            };

            if ($exam !== null) {
                $examDays[$exam->toDateString()] = true;
            }

            $status = match (true) {
                $complete => 'complete',
                $exam === null => 'missing_exam',
                $exam->lt($today) => 'exam_passed',
                $remaining === null => 'missing_estimate',
                $deadline->lt($today) => 'target_passed',
                $deadline->gt($horizon) => 'outside_horizon',
                default => 'pending',
            };

            $rows[$subject->getKey()] = [
                'subject' => $subject->name,
                'exam_on' => $exam?->toDateString(),
                'finish_by' => $deadline?->toDateString(),
                'focus' => $subject->exam_study_focus,
                'attendance_rate' => $stats['rate'] === null ? null : round($stats['rate'], 1),
                'remaining_minutes' => $remaining,
                'syllabus_percent' => $tracker['percent'],
                'units' => array_map(fn (array $unit): array => array_diff_key($unit, ['topics' => true]), $tracker['units']),
                'pending_topics' => $pendingTopics,
                'estimate_source' => $complete ? null : ($allEstimated ? 'topic_estimates' : ($remaining !== null ? 'subject_estimate' : null)),
                'planned_minutes' => 0,
                'shortfall_minutes' => null,
                'projected_finish' => null,
                'status' => $status,
            ];
        }

        uasort($rows, fn (array $a, array $b): int => [
            $a['finish_by'] ?? '9999-12-31',
            $a['attendance_rate'] ?? 101,
            -($a['remaining_minutes'] ?? 0),
            $a['subject'],
        ] <=> [
            $b['finish_by'] ?? '9999-12-31',
            $b['attendance_rate'] ?? 101,
            -($b['remaining_minutes'] ?? 0),
            $b['subject'],
        ]);

        $pending = array_filter($rows, fn (array $row): bool => $row['status'] === 'pending');
        if ($pending !== []) {
            $last = max(array_column($pending, 'finish_by'));
            $classes = TimetableSlot::query()
                ->where('timetable_slots.user_id', $user->getKey())
                ->whereHas('subject', fn ($query) => $query
                    ->where('user_id', $user->getKey())
                    ->where('semester_id', $semester->getKey()))
                ->orderBy('start_time')
                ->get()
                ->groupBy('weekday');

            for ($date = $today; $date->toDateString() <= $last; $date = $date->addDay()) {
                $day = $date->toDateString();
                if (isset($examDays[$day])) {
                    continue;
                }

                $start = CarbonImmutable::parse($day.' '.$startTime, $timezone);
                $end = $start->addMinutes($dailyMinutes)->min($date->addDay());
                $start = $start->max($now->startOfMinute()->addMinute());
                $busy = $day >= $semesterStart && $day <= $semesterEnd
                    ? $classes->get($date->dayOfWeek, collect())
                    : collect();

                foreach ($busy as $slot) {
                    if (! $slot->occursOn($date, $user)) {
                        continue;
                    }
                    $classStart = CarbonImmutable::parse($day.' '.$slot->start_time, $timezone);
                    $classEnd = CarbonImmutable::parse($day.' '.$slot->end_time, $timezone);
                    $this->allocate($rows, $blocks, $day, $start, $classStart->min($end));
                    $start = $start->max($classEnd);
                }
                $this->allocate($rows, $blocks, $day, $start, $end);
            }
        }

        foreach ($rows as &$row) {
            if ($row['status'] === 'pending') {
                $row['shortfall_minutes'] = $row['remaining_minutes'] - $row['planned_minutes'];
                $row['status'] = $row['shortfall_minutes'] === 0 ? 'fits' : 'shortfall';
            } elseif ($row['status'] === 'target_passed' || $row['status'] === 'complete') {
                $row['shortfall_minutes'] = $row['remaining_minutes'];
            }
        }
        unset($row);

        return [
            'timezone' => $timezone,
            'revision_days' => self::REVISION_DAYS,
            'daily_start' => $startTime,
            'daily_minutes' => $dailyMinutes,
            'subjects' => array_values($rows),
            'blocks' => $blocks,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function topicsForBlock(array $row, int $minutes): array
    {
        if ($row['estimate_source'] !== 'topic_estimates') {
            return [];
        }

        $progress = 0;
        $topics = [];
        foreach ($row['pending_topics'] as $topic) {
            $end = $progress + $topic['minutes'];
            if ($end > $row['planned_minutes'] && $progress < $row['planned_minutes'] + $minutes) {
                $topics[] = $topic['unit'].': '.$topic['title'];
            }
            $progress = $end;
        }

        return $topics;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $blocks
     */
    private function allocate(array &$rows, array &$blocks, string $day, CarbonImmutable $start, CarbonImmutable $end): void
    {
        foreach ($rows as &$row) {
            if ($start->gte($end)) {
                break;
            }
            if ($row['status'] !== 'pending' || $day > $row['finish_by']) {
                continue;
            }
            $minutes = min($row['remaining_minutes'] - $row['planned_minutes'], (int) $start->diffInMinutes($end));
            if ($minutes <= 0) {
                continue;
            }
            $stop = $start->addMinutes($minutes);
            $blocks[] = [
                'date' => $day,
                'start' => $start->format('H:i'),
                'end' => $stop->isStartOfDay() ? '24:00' : $stop->format('H:i'),
                'subject' => $row['subject'],
                'minutes' => $minutes,
                'topics' => $this->topicsForBlock($row, $minutes),
            ];
            $row['planned_minutes'] += $minutes;
            if ($row['planned_minutes'] === $row['remaining_minutes']) {
                $row['projected_finish'] = $day;
            }
            $start = $stop;
        }
    }
}
