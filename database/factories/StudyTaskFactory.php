<?php

namespace Database\Factories;

use App\Enums\StudyTaskPriority;
use App\Models\StudyTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyTask> */
class StudyTaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'due_at' => now()->addDay(),
            'priority' => StudyTaskPriority::ImportantNotUrgent,
        ];
    }
}
