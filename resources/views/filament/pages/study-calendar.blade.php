<x-filament-panels::page>
    <style>
        .sd-guava-calendar .ec-toolbar { flex-wrap:wrap; row-gap:.55rem; }
        .sd-guava-calendar .ec-event { cursor:pointer; }
        .sd-guava-calendar .ec-title { text-align:center; }
    </style>
    <div class="sd-guava-calendar space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::badge color="primary">Class</x-filament::badge>
            <x-filament::badge color="warning">Exam</x-filament::badge>
            <x-filament::badge color="success">Video study</x-filament::badge>
            <x-filament::badge color="info">Catch-up</x-filament::badge>
            <p class="text-sm text-gray-600 dark:text-gray-300">Select a date or event to see that day’s agenda.</p>
        </div>

        @livewire(\App\Filament\Widgets\StudyCalendarWidget::class, ['focusDate' => $selectedDay, 'initialView' => $initialView], key('study-calendar-widget'))

        <x-filament::section heading="Day agenda" :description="$agendaDate">
            <div class="grid gap-3" wire:key="agenda-{{ $selectedDay }}">
                @forelse ($agenda as $event)
                    <article class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <x-filament::badge :color="match ($event['type']) { 'exam' => 'warning', 'youtube' => 'success', 'catch-up' => 'info', default => 'primary' }">
                            {{ match ($event['type']) { 'exam' => 'Exam', 'youtube' => 'Video study', 'catch-up' => 'Catch-up', default => 'Class' } }}
                        </x-filament::badge>
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $event['name'] }}</p>
                            <p class="text-sm text-gray-600 dark:text-gray-300">
                                @if ($event['start'] !== null)
                                    {{ $event['start'] }}–{{ $event['end'] }}
                                @endif
                                @if (filled($event['note']))
                                    {{ $event['start'] !== null ? ' · ' : '' }}{{ $event['note'] }}
                                @endif
                            </p>
                        </div>
                    </article>
                @empty
                    <p class="text-sm text-gray-600 dark:text-gray-300">No classes, exams, or study blocks planned for this day.</p>
                @endforelse
                <div class="flex flex-wrap items-center gap-2">
                    <x-filament::button :href="$timetableUrl" tag="a" size="sm" color="gray">Edit timetable</x-filament::button>
                    <x-filament::button :href="$subjectsUrl" tag="a" size="sm" color="gray">Manage exam dates</x-filament::button>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
