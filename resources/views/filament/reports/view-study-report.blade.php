<x-filament-panels::page>
    @php
        $payload = $this->getRecord()->payload ?? [];
        $attendance = $payload['attendance'] ?? [];
        $syllabus = $payload['syllabus'] ?? [];
        $quizzes = $payload['quizzes'] ?? [];
        $percent = static fn ($value): string => $value === null ? 'No classes' : number_format((float) $value, 1).'%';
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section>
            <x-slot name="heading">Attendance</x-slot>
            <x-slot name="description">Elapsed classes in this report period.</x-slot>
            <div class="space-y-3">
                <p class="text-xl font-semibold">{{ $percent($attendance['percentage'] ?? null) }}</p>
                <p class="text-sm">{{ $attendance['present'] ?? 0 }} present of {{ $attendance['expected'] ?? 0 }} expected · {{ $attendance['absent'] ?? 0 }} absent · {{ $attendance['unmarked'] ?? 0 }} unmarked</p>
                @foreach ($attendance['subjects'] ?? [] as $subject)
                    <div class="border-t border-gray-200 pt-3 dark:border-white/10">
                        <p class="break-words font-medium">{{ $subject['name'] }} · {{ $percent($subject['percentage']) }}</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $subject['present'] }} of {{ $subject['expected'] }} present · {{ $subject['absent'] }} absent · {{ $subject['unmarked'] }} unmarked</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Syllabus</x-slot>
            <x-slot name="description">Progress at the time the report was generated.</x-slot>
            <div class="space-y-3">
                <p class="text-xl font-semibold">{{ $syllabus['completed'] ?? 0 }} of {{ $syllabus['topics'] ?? 0 }} topics complete</p>
                <p class="text-sm">{{ $syllabus['completed_in_period'] ?? 0 }} completed during this period.</p>
                @forelse ($syllabus['subjects'] ?? [] as $subject)
                    <div class="border-t border-gray-200 pt-3 dark:border-white/10">
                        <p class="break-words font-medium">{{ $subject['name'] }}</p>
                        <p class="text-sm">{{ $subject['completed'] }} of {{ $subject['topics'] }} complete · {{ $subject['completed_in_period'] }} during this period</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">
                            {{ $subject['readiness'] }}
                            @if ($subject['revision_target'] ?? null)
                                · Revision target: <time datetime="{{ $subject['revision_target'] }}">{{ \Illuminate\Support\Carbon::parse($subject['revision_target'])->format('j M Y') }}</time>
                            @endif
                            @if ($subject['exam_date'] ?? null)
                                · Exam: <time datetime="{{ $subject['exam_date'] }}">{{ \Illuminate\Support\Carbon::parse($subject['exam_date'])->format('j M Y') }}</time>
                            @endif
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-gray-600 dark:text-gray-400">No syllabus topics were recorded.</p>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Quiz results</x-slot>
            <x-slot name="description">Completed attempts in this report period.</x-slot>
            @if (($quizzes['attempts'] ?? 0) === 0)
                <p class="text-sm">Not tested yet in this period.</p>
            @else
                <p class="text-xl font-semibold">{{ $quizzes['correct'] }} of {{ $quizzes['questions'] }} correct</p>
                <p class="text-sm">{{ $quizzes['attempts'] }} {{ \Illuminate\Support\Str::plural('attempt', $quizzes['attempts']) }}</p>
                @forelse ($quizzes['weak_spots'] ?? [] as $spot)
                    <div class="mt-3 border-t border-gray-200 pt-3 dark:border-white/10">
                        <p class="break-words text-sm font-medium">{{ $spot['subject'] }}: {{ $spot['topic'] }}</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $spot['missed'] }} missed{{ empty($spot['source']) ? '' : ' · '.$spot['source'] }}</p>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">No missed topics were identified.</p>
                @endforelse
            @endif
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">What to do next</x-slot>
            @if (empty($payload['next_actions']))
                <p class="text-sm">No study actions suggested for this report.</p>
            @else
                <ol class="list-decimal space-y-3 ps-5 text-sm">
                    @foreach ($payload['next_actions'] as $action)
                        <li class="break-words">{{ $action }}</li>
                    @endforeach
                </ol>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
