<?php

namespace App\Actions;

use App\Models\Subject;
use App\Models\SyllabusTopic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManageSubjectSyllabus
{
    /**
     * @param  array<string, mixed>  $input
     * @return list<array{title:string, topics:list<string>}>
     */
    public function normalize(array $input): array
    {
        $validated = Validator::make($input, [
            'units' => ['required', 'array', 'min:1', 'max:25'],
            'units.*' => ['array:title,topics'],
            'units.*.title' => ['required', 'string', 'max:180'],
            'units.*.topics' => ['required', 'array', 'min:1', 'max:60'],
            'units.*.topics.*' => ['required', 'string', 'max:180'],
        ])->validate();

        $units = [];
        foreach ($validated['units'] as $entry) {
            $title = Str::squish($entry['title']);
            $unitKey = $this->key($title);
            $units[$unitKey] ??= ['title' => $title, 'topics' => []];
            foreach ($entry['topics'] as $topic) {
                $name = Str::squish($topic);
                $units[$unitKey]['topics'][$this->key($name)] ??= $name;
            }
        }

        $result = array_values(array_map(fn (array $unit): array => [
            'title' => $unit['title'], 'topics' => array_values($unit['topics']),
        ], $units));
        if (array_sum(array_map(fn (array $unit): int => count($unit['topics']), $result)) > 250) {
            throw ValidationException::withMessages(['units' => 'Import up to 250 topics at once.']);
        }

        return $result;
    }

    /** @return list<array{title:string, topics:list<string>}> */
    public function fromDraft(string $draft): array
    {
        $units = [];
        foreach (preg_split('/\R/u', $draft) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '# ')) {
                $units[] = ['title' => substr($line, 2), 'topics' => []];
            } elseif (str_starts_with($line, '- ') && $units !== []) {
                $units[array_key_last($units)]['topics'][] = substr($line, 2);
            } else {
                throw ValidationException::withMessages(['units' => 'Use "# Unit title" for headings and "- Topic" for topics.']);
            }
        }

        return $this->normalize(['units' => $units]);
    }

    /** @param list<array{title:string, topics:list<string>}> $units */
    public function toDraft(array $units): string
    {
        return implode("\n\n", array_map(fn (array $unit): string => '# '.$unit['title']."\n- ".implode("\n- ", $unit['topics']), $units));
    }

    /**
     * @param  list<array{title:string, topics:list<string>}>  $units
     * @return array{new:int, existing:int, kept_outside_draft:int}
     */
    public function changes(User $user, Subject $subject, array $units): array
    {
        $subject = $this->owned($user, $subject);
        $saved = $subject->syllabusUnits()->with('topics')->get()->keyBy('name_key');
        $new = $existing = 0;
        foreach ($units as $unit) {
            $savedTopics = $saved->get($this->key($unit['title']))?->topics->keyBy('name_key');
            foreach ($unit['topics'] as $topic) {
                if ($savedTopics?->has($this->key($topic))) {
                    $existing++;
                } else {
                    $new++;
                }
            }
        }

        return [
            'new' => $new,
            'existing' => $existing,
            'kept_outside_draft' => $saved->sum(fn ($unit): int => $unit->topics->count()) - $existing,
        ];
    }

    /** @param list<array{title:string, topics:list<string>}> $units */
    public function merge(User $user, Subject $subject, array $units): void
    {
        $units = $this->normalize(['units' => $units]);

        DB::transaction(function () use ($user, $subject, $units): void {
            $subject = $user->subjects()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();

            foreach ($units as $entry) {
                $unit = $subject->syllabusUnits()->firstOrCreate(['name_key' => $this->key($entry['title'])], ['title' => $entry['title']]);
                foreach ($entry['topics'] as $name) {
                    $unit->topics()->firstOrCreate(['name_key' => $this->key($name)], ['title' => $name]);
                }
            }
        });
    }

    public function complete(User $user, Subject $subject, int $topic, bool $complete): void
    {
        $record = $this->topic($this->owned($user, $subject), $topic);
        if ($complete !== ($record->completed_at !== null)) {
            $record->update(['completed_at' => $complete ? now() : null]);
        }
    }

    public function estimate(User $user, Subject $subject, int $topic, ?int $minutes): void
    {
        Validator::make(['minutes' => $minutes], ['minutes' => ['nullable', 'integer', 'between:1,6000']])->validate();
        $this->topic($this->owned($user, $subject), $topic)->update(['estimated_minutes' => $minutes]);
    }

    /** @return array<string, mixed> */
    public function progress(Subject $subject): array
    {
        $units = [];
        $pending = [];
        $total = $completed = 0;
        $loaded = $subject->relationLoaded('syllabusUnits')
            ? $subject->syllabusUnits
            : $subject->syllabusUnits()->with('topics')->get();

        foreach ($loaded as $unit) {
            $unitCompleted = 0;
            $topics = [];
            foreach ($unit->topics as $topic) {
                $done = $topic->completed_at !== null;
                $topicRow = ['id' => $topic->id, 'title' => $topic->title, 'completed' => $done, 'minutes' => $topic->estimated_minutes];
                $topics[] = $topicRow;
                if ($done) {
                    $unitCompleted++;
                } else {
                    $pending[] = ['unit' => $unit->title, 'title' => $topic->title, 'minutes' => $topic->estimated_minutes];
                }
            }
            $total += count($topics);
            $completed += $unitCompleted;
            $units[] = [
                'title' => $unit->title, 'total' => count($topics), 'completed' => $unitCompleted,
                'percent' => $this->percent($unitCompleted, count($topics)), 'topics' => $topics,
            ];
        }

        return [
            'total' => $total, 'completed' => $completed, 'percent' => $this->percent($completed, $total),
            'units' => $units, 'pending' => $pending,
        ];
    }

    private function topic(Subject $subject, int $topic): SyllabusTopic
    {
        return SyllabusTopic::query()->whereKey($topic)
            ->whereHas('unit', fn ($query) => $query->where('subject_id', $subject->getKey()))
            ->firstOrFail();
    }

    private function owned(User $user, Subject $subject): Subject
    {
        return $user->subjects()->whereKey($subject->getKey())->firstOrFail();
    }

    private function key(string $title): string
    {
        return hash('sha256', Str::lower(Str::squish($title)));
    }

    private function percent(int $completed, int $total): ?float
    {
        return $total === 0 ? null : round($completed / $total * 100, 1);
    }
}
