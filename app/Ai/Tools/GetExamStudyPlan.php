<?php

namespace App\Ai\Tools;

use App\Actions\BuildExamStudyPlan;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetExamStudyPlan implements Tool
{
    public function __construct(private readonly User $user, private readonly Semester $semester) {}

    public function description(): Stringable|string
    {
        return 'Compute the linked student exam deadlines, workload shortfalls, subject priorities and proposed study blocks for finishing 14 days before each exam. Use for exam dates, syllabus pacing or study timetable questions.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ((int) $this->semester->user_id !== (int) $this->user->getKey()) {
            return 'No active semester exam plan is available.';
        }

        $args = $request->validate([
            'start_time' => ['sometimes', 'required', 'date_format:H:i'],
            'daily_minutes' => ['sometimes', 'required', 'integer', 'min:15', 'max:360'],
        ]);

        $plan = app(BuildExamStudyPlan::class)->build(
            $this->user,
            $this->semester,
            $args['start_time'] ?? '18:00',
            (int) ($args['daily_minutes'] ?? 90),
        );
        $plan['subjects'] = array_map(function (array $subject): array {
            $subject['pending_topic_count'] = count($subject['pending_topics']);
            $subject['pending_topics'] = array_slice($subject['pending_topics'], 0, 10);

            return $subject;
        }, $plan['subjects']);
        $plan['total_blocks'] = count($plan['blocks']);
        $plan['blocks'] = array_slice($plan['blocks'], 0, 21);

        return json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_time' => $schema->string()->description('Local start time of the daily study window, HH:MM. Default 18:00.'),
            'daily_minutes' => $schema->integer()->min(15)->max(360)->description('Minutes in the daily study window. Default 90.'),
        ];
    }
}
