<x-filament-panels::page>
    <x-filament::section heading="Plan around missed classes" description="Pick a deadline and the time you can study. Replan never changes the official timetable or your attendance marks.">
        @if ($semesters->isEmpty())
            <p>Create a semester and add its timetable before generating a plan.</p>
        @else
            <form wire:submit="generate" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1">Semester
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model="semesterId">
                                <option value="">Choose a semester</option>
                                @foreach ($semesters as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('semesterId') <span role="alert">{{ $message }}</span> @enderror
                    </label>
                    <label class="space-y-1">Plan through
                        <x-filament::input.wrapper><x-filament::input type="date" wire:model="settings.deadline" required /></x-filament::input.wrapper>
                        @error('settings.deadline') <span role="alert">{{ $message }}</span> @enderror
                    </label>
                    <label class="space-y-1">Study from
                        <x-filament::input.wrapper><x-filament::input type="time" wire:model="settings.from" required /></x-filament::input.wrapper>
                        @error('settings.from') <span role="alert">{{ $message }}</span> @enderror
                    </label>
                    <label class="space-y-1">Study until
                        <x-filament::input.wrapper><x-filament::input type="time" wire:model="settings.to" required /></x-filament::input.wrapper>
                        @error('settings.to') <span role="alert">{{ $message }}</span> @enderror
                    </label>
                    @foreach (['dailyMinutes' => ['Daily study limit', [15, 30, 45, 60, 90, 120]], 'lessonMinutes' => ['Study time per missed lesson', [15, 30, 45, 60, 90]], 'blockMinutes' => ['Preferred block length', [15, 30, 45, 60]]] as $key => [$label, $options])
                        <label class="space-y-1">{{ $label }}
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model="settings.{{ $key }}">
                                    @foreach ($options as $minutes)
                                        <option value="{{ $minutes }}">{{ $minutes }} min</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                            @error('settings.' . $key) <span role="alert">{{ $message }}</span> @enderror
                        </label>
                    @endforeach
                    <label class="space-y-1">Attendance target (%)
                        <x-filament::input.wrapper><x-filament::input type="number" min="1" max="100" wire:model="settings.target" required /></x-filament::input.wrapper>
                        @error('settings.target') <span role="alert">{{ $message }}</span> @enderror
                    </label>
                </div>
                <x-filament::button type="submit">Generate preview</x-filament::button>
            </form>
        @endif
    </x-filament::section>

    @if ($preview !== [])
        <x-filament::section heading="Catch-up plan" description="Edit dates and times before approval. Classes, exam days and reserved video blocks are protected. Catch-up time does not count as attendance.">
            @if ($preview['shortfall'] > 0)
                <p class="mb-4 font-semibold" role="status">{{ $preview['shortfall'] }} minutes could not be scheduled before the deadlines. Increase your study time or extend the plan if possible. A subject with an exam must finish before exam day.</p>
            @endif
            @if ($preview['rows'] === [])
                <p>{{ $preview['lessons'] === 0 ? 'No marked absences need catch-up time for this semester.' : 'No available study slots matched this plan.' }}</p>
            @else
                <form wire:submit="approve" class="space-y-4">
                    <div class="grid gap-3">
                        @foreach ($preview['rows'] as $i => $row)
                            <div wire:key="preview-block-{{ $i }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                <div>
                                    <p class="font-semibold">{{ $row['subject'] }} · {{ $row['minutes'] }} min</p>
                                    <p class="text-sm">Missed {{ $row['missed'] }} · schedule by {{ $row['deadline'] }}</p>
                                </div>
                                <label class="space-y-1">Date and start time
                                    <x-filament::input.wrapper><x-filament::input type="datetime-local" wire:model="starts.{{ $i }}" required /></x-filament::input.wrapper>
                                    @error('starts.' . $i) <span role="alert">{{ $message }}</span> @enderror
                                </label>
                            </div>
                        @endforeach
                    </div>
                    @error('plan') <p role="alert">{{ $message }}</p> @enderror
                    @error('starts') <p role="alert">{{ $message }}</p> @enderror
                    <p class="text-sm">Approval replaces unfinished catch-up blocks for this semester. Completed blocks and other tasks stay as they are.</p>
                    <x-filament::button type="submit">{{ $preview['shortfall'] > 0 ? 'Approve scheduled blocks only' : 'Approve catch-up plan' }}</x-filament::button>
                </form>
            @endif
        </x-filament::section>

        <x-filament::section heading="Attendance target" description="How many scheduled classes to attend by your chosen deadline, or semester end if that comes first.">
            <div class="grid gap-3">
                @forelse ($preview['attendance'] as $row)
                    <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <p class="font-semibold">{{ $row['subject'] }} · {{ $row['target'] }}% target</p>
                        <p class="text-sm">{{ $row['present'] }} attended out of {{ $row['expected'] }} elapsed · {{ $row['future'] }} upcoming through {{ $row['through'] }}</p>
                        @if ($row['required'] === null)
                            <p>No timetable sessions to calculate from.</p>
                        @elseif ($row['reachable'])
                            <p class="font-semibold">Attend at least {{ $row['required'] }} of the {{ $row['future'] }} upcoming classes.</p>
                        @else
                            <p class="font-semibold">Not reachable by this deadline. Even attending every remaining class gives {{ number_format($row['max'], 1) }}%.</p>
                        @endif
                    </div>
                @empty
                    <p>No subjects in this semester.</p>
                @endforelse
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
