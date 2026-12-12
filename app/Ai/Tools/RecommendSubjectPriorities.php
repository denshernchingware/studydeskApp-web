<?php

namespace App\Ai\Tools;

use App\Actions\AttendanceStatistics;
use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class RecommendSubjectPriorities implements Tool
{
    public function __construct(
        private readonly User $user,
        private readonly Semester $semester,
        private readonly AttendanceStatistics $attendanceStatistics,
    ) {}

    public function description(): Stringable|string
    {
        return 'Rank subjects by timetable-based attendance gaps and upcoming classes. This is not a measure of syllabus coverage.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ((int) $this->semester->user_id !== (int) $this->user->getKey()) {
            return 'No active semester data is available for ranking.';
        }

        $timezone = (string) config('app.timezone');
        $now = CarbonImmutable::now($timezone);
        $today = $now->startOfDay();
        $recentStart = $today->subDays(6);
        $progress = collect($this->attendanceStatistics->forSemester($this->user, $this->semester));
        if ($progress->isEmpty()) {
            return 'There are no subjects in the active semester to rank.';
        }

        $recent = collect($this->attendanceStatistics->forPeriod($this->user, $this->semester, $recentStart, $today))
            ->keyBy(fn (array $row) => $row['subject']->getKey());
        $scheduleStart = $today->max(CarbonImmutable::parse($this->semester->starts_on->toDateString(), $timezone))
            ->max(CarbonImmutable::parse($this->user->study_start_date->toDateString(), $timezone));
        $scheduleEnd = $today->addDays(6)->min(CarbonImmutable::parse($this->semester->ends_on->toDateString(), $timezone));
        $nextBySubject = [];

        if ($scheduleStart->lte($scheduleEnd)) {
            $slots = $this->user->timetableSlots()
                ->whereDate('effective_from', '<=', $scheduleEnd->toDateString())
                ->whereIn('subject_id', $progress->map(fn ($row) => $row['subject']->getKey()))
                ->orderBy('start_time')
                ->get();

            for ($date = $scheduleStart; $date->lte($scheduleEnd); $date = $date->addDay()) {
                foreach ($slots as $slot) {
                    if (isset($nextBySubject[$slot->subject_id]) || ! $slot->occursOn($date, $this->user)) {
                        continue;
                    }
                    $candidate = CarbonImmutable::parse($date->toDateString().' '.$slot->start_time, $timezone);
                    if ($candidate->gte($now)) {
                        $nextBySubject[$slot->subject_id] = $candidate;
                    }
                }
            }
        }

        $ranked = $progress->map(function (array $row) use ($recent, $nextBySubject, $today): array {
            $subject = $row['subject'];
            $recentRow = $recent->get($subject->getKey());
            $recentRate = $recentRow['rate'];
            $next = $nextBySubject[$subject->getKey()] ?? null;
            $overallGap = $row['rate'] === null ? 0 : (100 - $row['rate']) / 100 * 50;
            $recentGap = $recentRate === null ? 0 : (100 - $recentRate) / 100 * 35;
            $soon = $next !== null && $next->lte($today->addDays(2)->endOfDay());

            return [
                'subject' => $subject->name,
                'priority_score' => round($overallGap + $recentGap + ($soon ? 15 : 0), 1),
                'present_to_date' => $row['present'],
                'expected_to_date' => $row['expected_sessions'],
                'recent_present' => $recentRow['present'],
                'recent_absent' => $recentRow['absent'],
                'recent_unmarked' => $recentRow['unmarked_sessions'],
                'recent_expected' => $recentRow['expected_sessions'],
                'recent_attendance_rate_percent' => $recentRate === null ? null : round($recentRate, 1),
                'next_session' => $next?->toDateTimeString(),
                'factors' => [
                    sprintf('%d of %d scheduled sessions to date marked Present', $row['present'], $row['expected_sessions']),
                    sprintf('last seven days: %d present, %d explicitly absent, %d unmarked',
                        $recentRow['present'], $recentRow['absent'], $recentRow['unmarked_sessions']),
                    $next === null ? 'no class is scheduled in the next seven days' : 'next class is '.$next->format('D g:i A'),
                ],
            ];
        })->sortByDesc('priority_score')->take(10)->values()->all();

        return json_encode([
            'method' => 'attendance gap to date (0-50), recent attendance gap (0-35), class within two days (+15). Rates are present / elapsed timetable sessions.',
            'recent_window' => [$recentStart->toDateString(), $today->toDateString()],
            'timezone' => $timezone,
            'priorities' => $ranked,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
