<?php

namespace App\Actions\Telegram;

use App\Models\StudyTask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BuildDailyTaskSchedule
{
    // Two sections plus header and omitted-count labels fit within one Telegram message.
    private const SECTION_LIMIT = 1700;

    public function build(User $user, CarbonImmutable $day): string
    {
        $today = $day->setTimezone((string) config('app.timezone'))->startOfDay();
        $todayTasks = $user->studyTasks()->open()->where('due_at', '>=', $today)->where('due_at', '<', $today->addDay());
        $overdueTasks = $user->studyTasks()->open()->where('due_at', '<', $today);
        $todayCount = (clone $todayTasks)->count();
        $overdueCount = (clone $overdueTasks)->count();
        $heading = 'Schedule for today · '.$today->format('D j M Y');

        if ($todayCount === 0 && $overdueCount === 0) {
            return $heading."\n\nNo unfinished tasks due today or overdue.";
        }

        return implode("\n\n", [
            $heading,
            $this->formatSection($todayTasks, "Due today ($todayCount)", $todayCount, $today, false),
            $this->formatSection($overdueTasks, "Overdue ($overdueCount)", $overdueCount, $today, true),
        ]);
    }

    private function formatSection(HasMany $tasks, string $heading, int $count, CarbonImmutable $today, bool $overdue): string
    {
        if ($count === 0) {
            return $heading."\nNone.";
        }

        $lines = [$heading];
        $units = $this->utf16Length($heading);
        $shown = 0;
        foreach ($tasks->byPriority()->limit(60)->get() as $task) {
            $line = $this->formatTask($task, $today, $overdue);
            $nextUnits = $units + 1 + $this->utf16Length($line);
            if ($nextUnits > self::SECTION_LIMIT) {
                break;
            }

            $lines[] = $line;
            $units = $nextUnits;
            $shown++;
        }

        if ($shown < $count) {
            $remaining = $count - $shown;
            $lines[] = sprintf('+ %d more %s not shown', $remaining, Str::plural('task', $remaining));
        }

        return implode("\n", $lines);
    }

    private function formatTask(StudyTask $task, CarbonImmutable $today, bool $overdue): string
    {
        $due = $task->due_at->setTimezone($today->timezone);
        $dateFormat = $due->year === $today->year ? 'j M, H:i' : 'j M Y, H:i';
        $label = $due->format($overdue ? $dateFormat : 'H:i');
        $title = Str::squish(preg_replace('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $task->title) ?? '');
        $title = Str::limit($title === '' ? 'Untitled task' : $title, 110, '…');

        return sprintf('• %s: %s (%s)', $label, $title, $task->priority->label());
    }

    private function utf16Length(string $text): int
    {
        return intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }
}
