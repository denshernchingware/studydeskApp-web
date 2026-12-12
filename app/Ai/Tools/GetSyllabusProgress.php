<?php

namespace App\Ai\Tools;

use App\Actions\ManageSubjectSyllabus;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSyllabusProgress implements Tool
{
    public function __construct(private readonly User $user, private readonly Semester $semester) {}

    public function description(): Stringable|string
    {
        return 'Read the saved syllabus and topic completion by subject and unit for the linked student. Use for what to study, remaining topics, or progress questions. Optional exact subject name returns a detailed topic list.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ((int) $this->semester->user_id !== (int) $this->user->getKey()) {
            return 'No active semester syllabus is available.';
        }

        $args = $request->validate(['subject' => ['sometimes', 'required', 'string', 'max:70']]);
        $name = isset($args['subject']) ? mb_strtolower(trim($args['subject'])) : null;
        $subjects = $this->user->subjects()
            ->where('semester_id', $this->semester->getKey())
            ->with('syllabusUnits.topics')
            ->orderBy('name')
            ->get();
        if ($name !== null) {
            $subjects = $subjects->filter(fn (Subject $subject): bool => mb_strtolower($subject->name) === $name);
        }

        $syllabus = app(ManageSubjectSyllabus::class);
        $rows = $subjects->map(function (Subject $subject) use ($syllabus, $name): array {
            $progress = $syllabus->progress($subject);
            unset($progress['pending']);
            foreach ($progress['units'] as &$unit) {
                $unit['remaining'] = $unit['total'] - $unit['completed'];
                if ($name === null) {
                    unset($unit['topics']);
                } else {
                    $unit['topics'] = array_map(fn (array $topic): array => array_diff_key($topic, ['id' => true]), $unit['topics']);
                }
            }
            unset($unit);

            return ['subject' => $subject->name] + $progress;
        });

        return json_encode(['subjects' => $rows->values()->all()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['subject' => $schema->string()->description('Exact saved subject name, if known; omit to list subject and unit summaries.')];
    }
}
