<?php

namespace App\Actions;

use App\Models\StudyTask;
use App\Models\User;

class BuildAdvisorTaskContext
{
    public function __construct(private readonly ScreenStudyDeskAiInput $screen) {}

    public function build(User $user): array
    {
        $query = $user->studyTasks()->open();
        $total = (clone $query)->count();
        $tasks = $query->byPriority()->limit(12)->get();

        if ($tasks->isEmpty()) {
            return ['available' => true, 'total_open' => 0, 'tasks' => []];
        }

        if ($this->screen->rejection('advisor_task_context', (int) $user->id, ...$tasks->pluck('title')->all()) !== null) {
            return ['available' => false, 'tasks' => []];
        }

        return [
            'available' => true,
            'total_open' => $total,
            'tasks' => $tasks->map(fn (StudyTask $task): array => [
                'name' => $task->title,
                'due_at' => $task->due_at->toIso8601String(),
                'overdue' => $task->due_at->isPast(),
                'priority' => $task->priority->label(),
                'rank' => $task->priority->value,
                'suggested_handling' => $task->priority->guidance(),
            ])->all(),
        ];
    }
}
