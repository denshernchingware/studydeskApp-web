<?php

namespace App\Ai\Tools;

use App\Models\Semester;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSemesterSubjects implements Tool
{
    public function __construct(private readonly User $user, private readonly Semester $semester) {}

    public function description(): Stringable|string
    {
        return 'Read the subjects for the active semester. Use the study schedule tool for scheduled sessions.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ((int) $this->semester->user_id !== (int) $this->user->getKey()) {
            return 'No active semester data is available.';
        }

        $subjects = $this->user->subjects()
            ->where('semester_id', $this->semester->getKey())
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->map(fn ($subject): array => ['name' => $subject->name, 'code' => $subject->code])
            ->all();

        return json_encode([
            'semester' => $this->semester->name,
            'starts_on' => $this->semester->starts_on->toDateString(),
            'ends_on' => $this->semester->ends_on->toDateString(),
            'subjects' => $subjects,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
