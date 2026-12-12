<div class="space-y-5">
    <p class="text-sm text-gray-600 dark:text-gray-300">
        Finish each syllabus 14 days before its exam. This is a suggested personal study plan, not a change to your class timetable.
        Set exam dates and estimate remaining study time in Subjects. Attendance helps rank ties, but cannot tell how much syllabus is left.
    </p>

    <div class="grid gap-4 sm:grid-cols-2">
        <label class="grid gap-1">
            <span class="text-sm font-medium">Daily study start</span>
            <x-filament::input.wrapper>
                <x-filament::input type="time" wire:model.live.blur="examPlanStart" />
            </x-filament::input.wrapper>
        </label>
        <label class="grid gap-1">
            <span class="text-sm font-medium">Daily study window (minutes)</span>
            <x-filament::input.wrapper>
                <x-filament::input type="number" min="15" max="360" wire:model.live.blur="examPlanMinutes" />
            </x-filament::input.wrapper>
        </label>
    </div>

    @if ($plan === null)
        <p class="text-sm text-danger-600">Enter a study start time and between 15 and 360 minutes per day.</p>
    @elseif ($plan['subjects'] === [])
        <p class="text-sm">Add subjects to your active semester first.</p>
    @else
        <p class="text-sm text-gray-600 dark:text-gray-300">
            Time zone: {{ $plan['timezone'] }}. Uses the classes and exams recorded in your active semester.
            If your timetable has gaps, check the suggested times before using them.
        </p>
        <div class="space-y-2">
            <h3 class="font-semibold">Syllabus outlook</h3>
            @foreach ($plan['subjects'] as $row)
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <p class="font-medium">{{ $row['subject'] }}</p>
                    <p class="text-sm">Exam: {{ $row['exam_on'] ?? 'Not set' }} · Finish by: {{ $row['finish_by'] ?? '—' }}</p>
                    <p class="text-sm">
                        @switch($row['status'])
                            @case('complete') Syllabus already marked complete. @break
                            @case('missing_exam') Add an exam date to plan this subject. @break
                            @case('missing_estimate') Add time estimates for unfinished topics, or enter a subject-level estimate. @break
                            @case('exam_passed') This exam date has passed. @break
                            @case('target_passed') The 14-day target has passed. {{ $row['shortfall_minutes'] }} minutes still estimated. @break
                            @case('outside_horizon') This target is outside the one-year planning window. @break
                            @case('fits') On track if you follow the plan: {{ $row['planned_minutes'] }} minutes, finishing {{ $row['projected_finish'] }}. @break
                            @case('shortfall') {{ $row['planned_minutes'] }} minutes fit. Find {{ $row['shortfall_minutes'] }} more minutes before the target or adjust the deadline expectation. @break
                        @endswitch
                    </p>
                    @if ($row['syllabus_percent'] !== null)
                        <p class="text-sm">Tracked syllabus: {{ $row['syllabus_percent'] }}% · {{ count($row['pending_topics']) }} topics left.</p>
                        @if ($row['pending_topics'] !== [])
                            <p class="text-sm">Next unchecked topics: {{ collect($row['pending_topics'])->take(3)->map(fn (array $topic): string => $topic['unit'].': '.$topic['title'])->join('; ') }}.</p>
                        @endif
                    @endif
                    @if (filled($row['focus']))
                        <p class="text-sm">Your study focus: {{ $row['focus'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="space-y-2">
            <h3 class="font-semibold">Suggested study blocks</h3>
            @forelse (collect($plan['blocks'])->groupBy('date') as $day => $blocks)
                <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <p class="font-medium">{{ \Carbon\CarbonImmutable::parse($day)->format('D, M j, Y') }}</p>
                    @foreach ($blocks as $block)
                        <p class="text-sm">{{ $block['start'] }}–{{ $block['end'] }} · {{ $block['subject'] }} ({{ $block['minutes'] }} min)</p>
                        @if ($block['topics'] !== [])
                            <p class="text-sm">{{ implode('; ', $block['topics']) }}</p>
                        @endif
                    @endforeach
                </div>
            @empty
                <p class="text-sm">No study blocks fit the current inputs.</p>
            @endforelse
        </div>
    @endif
</div>
