<?php

namespace App\Actions;

use App\Models\QuizAttempt;
use App\Models\Semester;
use App\Models\User;
use App\Models\YoutubeStudyBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class BuildStudyReport
{
    public function __construct(private readonly AttendanceStatistics $attendance) {}

    /**
     * Snapshot the owner's active semester. Start and end are inclusive local dates.
     *
     * @return array{semester_name: string|null, attendance: array, syllabus: array, quizzes: array, next_actions: list<string>, message: string}
     */
    public function build(User $user, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $publishedAt): array
    {
        $timezone = (string) config('app.timezone');
        $start = $start->setTimezone($timezone)->startOfDay();
        $publishedAt = $publishedAt->setTimezone($timezone);
        $through = $end->setTimezone($timezone)->endOfDay()->min($publishedAt);
        $semester = $this->attendance->selectedSemester($user, null);
        $semesterName = $semester?->name;

        $attendance = [
            'expected' => 0, 'present' => 0, 'absent' => 0, 'unmarked' => 0,
            'percentage' => null, 'subjects' => [],
        ];
        $syllabus = ['topics' => 0, 'completed' => 0, 'completed_in_period' => 0, 'subjects' => []];
        $quizzes = ['attempts' => 0, 'questions' => 0, 'correct' => 0, 'weak_spots' => []];

        if (! $semester instanceof Semester) {
            $nextActions = ['Set an active semester in StudyDesk to include your study activity.'];

            return compact('attendance', 'syllabus', 'quizzes') + [
                'semester_name' => $semesterName,
                'next_actions' => $nextActions,
                'message' => $this->format($semesterName, $publishedAt, $attendance, $syllabus, $quizzes, $nextActions),
            ];
        }

        $subjects = $user->subjects()->where('semester_id', $semester->id)->orderBy('name')->get();
        $attendance['subjects'] = array_map(
            fn (array $row): array => [
                'name' => $row['subject']->name,
                'expected' => $row['expected_sessions'],
                'present' => $row['present'],
                'absent' => $row['absent'],
                'unmarked' => $row['unmarked_sessions'],
                'percentage' => $row['rate'] === null ? null : round($row['rate'], 1),
            ],
            $this->attendance->forPeriod($user, $semester, $start, $through, $publishedAt),
        );

        foreach (['expected', 'present', 'absent', 'unmarked'] as $field) {
            $attendance[$field] = array_sum(array_column($attendance['subjects'], $field));
        }

        if ($attendance['expected'] > 0) {
            $attendance['percentage'] = round(100 * $attendance['present'] / $attendance['expected'], 1);
        }

        $subjects->load(['syllabusTopics' => fn ($query) => $query->where('syllabus_topics.created_at', '<=', $publishedAt)]);
        foreach ($subjects as $subject) {
            $topics = $subject->syllabusTopics;
            $completed = $topics->filter(fn ($topic): bool => $topic->completed_at !== null && $topic->completed_at->lte($publishedAt));
            $completedInPeriod = $completed->filter(fn ($topic): bool => $topic->completed_at->betweenIncluded($start, $through) && $through->gte($start))->count();
            $examDate = $subject->exam_on === null ? null : CarbonImmutable::parse($subject->exam_on->toDateString(), $timezone);
            $revisionTarget = $examDate?->subDays(BuildExamStudyPlan::REVISION_DAYS);
            $pending = $topics->count() - $completed->count();
            $elapsedDays = max(1, (int) $start->diffInDays($through->startOfDay()) + 1);
            $daysToTarget = $revisionTarget === null ? 0 : max(0, (int) $publishedAt->startOfDay()->diffInDays($revisionTarget));
            $readiness = match (true) {
                $topics->isEmpty() => 'No topics tracked',
                $pending === 0 => 'Syllabus complete',
                $examDate === null => 'No exam date set',
                $examDate->lt($publishedAt->startOfDay()) => 'Exam date passed',
                $revisionTarget->lt($publishedAt->startOfDay()) => 'Revision target passed',
                $completedInPeriod === 0 => 'Not enough progress to estimate',
                $completedInPeriod * $daysToTarget >= $pending * $elapsedDays => 'On pace at the recorded rate',
                default => 'Behind pace for the revision target',
            };
            $syllabus['subjects'][] = [
                'name' => $subject->name,
                'topics' => $topics->count(),
                'completed' => $completed->count(),
                'completed_in_period' => $completedInPeriod,
                'exam_date' => $examDate?->toDateString(),
                'revision_target' => $revisionTarget?->toDateString(),
                'readiness' => $readiness,
            ];
        }

        foreach (['topics', 'completed', 'completed_in_period'] as $field) {
            $syllabus[$field] = array_sum(array_column($syllabus['subjects'], $field));
        }

        $weakSpots = [];
        $subjects = $subjects->keyBy('id');
        QuizAttempt::query()->where('user_id', $user->id)->whereIn('subject_id', $subjects->keys())
            ->whereBetween('submitted_at', [$start, $through])
            ->chunkById(100, function ($attempts) use ($subjects, &$quizzes, &$weakSpots): void {
                foreach ($attempts as $attempt) {
                    $quizzes['attempts']++;
                    foreach ($attempt->questions as $index => $question) {
                        $quizzes['questions']++;
                        if (QuizAttempt::isCorrect($question, $attempt->answers[$index] ?? null)) {
                            $quizzes['correct']++;
                            continue;
                        }

                        $sourceId = (int) ($question['topic_id'] ?? 0);
                        $source = match (true) {
                            $sourceId < 0 => 'Library',
                            $sourceId > 0 => 'Syllabus',
                            default => 'Quiz',
                        };
                        $title = $question['topic_title'] ?? 'Unlabelled topic';
                        $key = $attempt->subject_id.':'.$sourceId.':'.$title;
                        $weakSpots[$key] ??= [
                            'subject' => $subjects[$attempt->subject_id]->name,
                            'topic' => $title,
                            'source' => $source,
                            'missed' => 0,
                        ];
                        $weakSpots[$key]['missed']++;
                    }
                }
            });

        $quizzes['weak_spots'] = array_values($weakSpots);
        usort($quizzes['weak_spots'], fn (array $a, array $b): int => [-$a['missed'], $a['subject'], $a['topic']] <=> [-$b['missed'], $b['subject'], $b['topic']]);
        $quizzes['weak_spots'] = array_slice($quizzes['weak_spots'], 0, 12);

        $nextActions = $this->nextActions($user, $publishedAt, $subjects->keys()->all(), $attendance, $syllabus, $quizzes);

        return compact('attendance', 'syllabus', 'quizzes') + [
            'semester_name' => $semesterName,
            'next_actions' => $nextActions,
            'message' => $this->format($semesterName, $publishedAt, $attendance, $syllabus, $quizzes, $nextActions),
        ];
    }

    /** @return list<string> */
    private function nextActions(User $user, CarbonImmutable $publishedAt, array $subjectIds, array $attendance, array $syllabus, array $quizzes): array
    {
        $actions = [];
        $examSubjects = array_values(array_filter($syllabus['subjects'], fn (array $row): bool => $row['exam_date'] !== null
            && $row['exam_date'] >= $publishedAt->toDateString()
            && $row['topics'] > $row['completed']));
        usort($examSubjects, fn (array $a, array $b): int => [$a['revision_target'], $a['name']] <=> [$b['revision_target'], $b['name']]);

        if ($examSubjects !== [] && $examSubjects[0]['revision_target'] <= $publishedAt->addDays(14)->toDateString()) {
            $row = $examSubjects[0];
            $remaining = $row['topics'] - $row['completed'];
            $actions[] = sprintf('Prioritize %s: %d %s left. Revision target: %s.',
                $this->label($row['name']), $remaining, Str::plural('topic', $remaining),
                CarbonImmutable::parse($row['revision_target'], $publishedAt->timezone)->format('j M'));
        }

        if ($weak = $quizzes['weak_spots'][0] ?? null) {
            $actions[] = sprintf('Review %s (%s), then retry a short quiz.',
                $this->label($weak['topic']), $this->label($weak['subject']));
        }

        $block = YoutubeStudyBlock::query()->with('video')
            ->where('user_id', $user->id)->whereNull('completed_at')
            ->whereBetween('starts_at', [$publishedAt, $publishedAt->addDays(7)])
            ->whereHas('video', fn ($query) => $query->where('user_id', $user->id)
                ->where(fn ($scope) => $scope->whereNull('subject_id')->orWhereIn('subject_id', $subjectIds)))
            ->orderBy('starts_at')->orderBy('id')->first();

        if ($block !== null) {
            $actions[] = sprintf('Keep your %s video study block: %s.',
                $block->starts_at->setTimezone($publishedAt->timezone)->format('D j M, H:i'), $this->label($block->video->title));
        }

        if ($attendance['unmarked'] > 0) {
            $actions[] = sprintf('Mark %d unrecorded %s in Attendance.', $attendance['unmarked'], Str::plural('class', $attendance['unmarked']));
        } elseif ($attendance['absent'] > 0) {
            $actions[] = 'Use your next free study block to catch up on the classes you missed.';
        }

        if ($quizzes['attempts'] === 0 && $syllabus['topics'] > 0) {
            $actions[] = 'Try a short quiz to find which topics need review.';
        }

        if ($actions === [] && $examSubjects !== []) {
            $row = $examSubjects[0];
            $actions[] = sprintf('Set aside a study block for %s before %s.', $this->label($row['name']), CarbonImmutable::parse($row['revision_target'], $publishedAt->timezone)->format('j M'));
        }

        return array_slice($actions, 0, 3);
    }

    private function format(?string $semesterName, CarbonImmutable $publishedAt, array $attendance, array $syllabus, array $quizzes, array $actions): string
    {
        $parts = [
            $attendance['expected'] === 0
                ? 'Attendance: no scheduled classes had started in this period.'
                : sprintf('Attendance: %d/%d present (%s%%), %d absent, %d unmarked.',
                    $attendance['present'], $attendance['expected'], number_format($attendance['percentage'], 1), $attendance['absent'], $attendance['unmarked']),
            $syllabus['topics'] === 0
                ? 'Syllabus: no topics tracked yet.'
                : sprintf('Syllabus: %d/%d topics complete overall, %d completed in this period.',
                    $syllabus['completed'], $syllabus['topics'], $syllabus['completed_in_period']),
            $quizzes['attempts'] === 0
                ? 'Quizzes: not tested in this period.'
                : sprintf('Quizzes: %d submitted, %d/%d questions correct.',
                    $quizzes['attempts'], $quizzes['correct'], $quizzes['questions']),
        ];
        if ($semesterName !== null) {
            array_unshift($parts, 'Active semester: '.$this->label($semesterName));
        }

        $upcomingExams = array_values(array_filter($syllabus['subjects'], fn (array $row): bool => $row['exam_date'] !== null
            && $row['exam_date'] >= $publishedAt->toDateString()));
        usort($upcomingExams, fn (array $a, array $b): int => [$a['exam_date'], $a['name']] <=> [$b['exam_date'], $b['name']]);

        if ($exam = $upcomingExams[0] ?? null) {
            array_splice($parts, count($parts) - 1, 0, sprintf('Revision: %s. %s (target %s).',
                $this->label($exam['name']), $exam['readiness'],
                CarbonImmutable::parse($exam['revision_target'], $publishedAt->timezone)->format('j M')));
        }

        foreach (array_slice($quizzes['weak_spots'], 0, 2) as $row) {
            $parts[] = sprintf('• %s, %s: %d missed%s.', $this->label($row['subject']), $this->label($row['topic']), $row['missed'],
                $row['source'] === 'Library' ? ' (Library)' : '');
        }

        if ($actions !== []) {
            $parts[] = "\nNext actions:";
            foreach ($actions as $i => $action) {
                $parts[] = ($i + 1).'. '.$action;
            }
        }

        return implode("\n", $parts);
    }

    private function label(string $label): string
    {
        return Str::limit(Str::squish($label), 80);
    }
}
