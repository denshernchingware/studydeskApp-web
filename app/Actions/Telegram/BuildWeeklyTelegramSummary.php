<?php

namespace App\Actions\Telegram;

use App\Actions\AttendanceStatistics;
use App\Models\Semester;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class BuildWeeklyTelegramSummary
{
    /**
     * Build the weekly report for one owner and semester.
     *
     * @return array{message: string, week_start: string, week_end: string, expected: int, marked: int, present: int, absent: int, unmarked: int, rate: float|null, subjects: array<int, array{name: string, expected: int, marked: int, present: int, absent: int, unmarked: int}>}
     */
    public function build(User $user, Semester $semester, CarbonImmutable $weekStart): array
    {
        $timezone = (string) config('app.timezone');
        $weekStart = $weekStart->setTimezone($timezone)->startOfDay();
        $weekEnd = $weekStart->addDays(6);
        $semesterEnd = CarbonImmutable::parse($semester->ends_on->toDateString(), $timezone)->startOfDay();
        $today = CarbonImmutable::today($timezone);
        $rangeEnd = $weekEnd->min($semesterEnd)->min($today);
        $isWeekInProgress = $weekEnd->gt($today);
        $displayEnd = $isWeekInProgress ? $rangeEnd : $weekEnd;

        $subjectSummaries = array_map(fn (array $summary): array => [
            'name' => $summary['subject']->name,
            'expected' => $summary['expected_sessions'],
            'marked' => $summary['marked_sessions'],
            'present' => $summary['present'],
            'absent' => $summary['absent'],
            'unmarked' => $summary['unmarked_sessions'],
        ], app(AttendanceStatistics::class)->forPeriod($user, $semester, $weekStart, $rangeEnd));

        $expected = array_sum(array_column($subjectSummaries, 'expected'));
        $present = array_sum(array_column($subjectSummaries, 'present'));
        $absent = array_sum(array_column($subjectSummaries, 'absent'));
        $marked = $present + $absent;
        $unmarked = max(0, $expected - $marked);
        $rate = $expected === 0 ? null : ($present / $expected) * 100;
        $message = $this->formatMessage($semester, $weekStart, $displayEnd, $isWeekInProgress, $expected, $marked, $present, $absent, $unmarked, $rate, $subjectSummaries);

        return [
            'message' => $message,
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'expected' => $expected,
            'marked' => $marked,
            'present' => $present,
            'absent' => $absent,
            'unmarked' => $unmarked,
            'rate' => $rate,
            'subjects' => $subjectSummaries,
        ];
    }

    /**
     * Format a short Telegram message and cap it below Telegram's text limit.
     *
     * @param  array<int, array{name: string, expected: int, marked: int, present: int, absent: int, unmarked: int}>  $subjects
     */
    private function formatMessage(
        Semester $semester,
        CarbonImmutable $weekStart,
        CarbonImmutable $displayEnd,
        bool $isWeekInProgress,
        int $expected,
        int $marked,
        int $present,
        int $absent,
        int $unmarked,
        ?float $rate,
        array $subjects,
    ): string {
        if ($expected === 0) {
            return sprintf(
                'No expected study sessions for %s during %s - %s%s.',
                $semester->name,
                $weekStart->format('M j, Y'),
                $displayEnd->format('M j, Y'),
                $isWeekInProgress ? ' (week to date)' : '',
            );
        }

        $message = sprintf(
            "Weekly study summary%s\n%s\n%s - %s\n\nExpected: %d | Marked: %d\nPresent: %d | Absent: %d\nUnmarked: %d | Attendance (Present / Expected): %s",
            $isWeekInProgress ? ' (week to date)' : '',
            $semester->name,
            $weekStart->format('M j, Y'),
            $displayEnd->format('M j, Y'),
            $expected,
            $marked,
            $present,
            $absent,
            $unmarked,
            $rate === null ? '-' : number_format($rate, 1).'%',
        );

        $attentionSubjects = array_values(array_filter($subjects, fn (array $subject): bool => $subject['unmarked'] > 0));

        if ($attentionSubjects === []) {
            return $message."\n\nAll scheduled sessions that have started are marked.";
        }

        $message .= "\n\nNeeds attention:";

        foreach (array_slice($attentionSubjects, 0, 8) as $subject) {
            $message .= sprintf("\n- %s: %d unmarked", $subject['name'], $subject['unmarked']);
        }

        if (count($attentionSubjects) > 8) {
            $message .= sprintf("\n+ %d more subject(s)", count($attentionSubjects) - 8);
        }

        return Str::limit($message, 3800, '...');
    }
}
