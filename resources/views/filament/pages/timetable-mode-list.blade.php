<x-filament-panels::page>
    @php
        $mode = $this->timetableMode();
        $user = \Filament\Facades\Filament::auth()->user();
        $today = \Carbon\CarbonImmutable::today(config('app.timezone'));
        $active = $user?->timetableModeOn($today);
        $upcoming = $user?->timetableModeChanges->first(fn ($change) => $change->effective_on->gt($today));
    @endphp
    <x-filament::section heading="Timetable setup" :description="$mode ? 'Choose which timetable StudyDesk uses for attendance.' : 'Choose a timetable mode before adding classes.'">
        <div class="flex flex-wrap items-center gap-3">
            @foreach (\App\Enums\TimetableMode::cases() as $option)
                <x-filament::button type="button" :color="$mode === $option ? 'primary' : 'gray'"
                    :aria-pressed="$mode === $option ? 'true' : 'false'"
                    wire:click="setTimetableMode('{{ $option->value }}')" wire:loading.attr="disabled" wire:target="setTimetableMode">
                    {{ $option->label() }}
                </x-filament::button>
            @endforeach
        </div>
        <p class="mt-3 text-sm">A switch starts the following Monday. Earlier attendance and expected sessions stay unchanged.</p>
        @if ($upcoming)
            <p class="mt-2 text-sm" role="status">{{ $upcoming->mode->label() }} starts {{ $upcoming->effective_on->format('D, M j, Y') }}. Until then, attendance uses {{ $active ? 'your current timetable' : 'your existing schedule' }}. You can set up the new timetable here now.</p>
        @elseif ($active)
            <p class="mt-2 text-sm">Active: {{ $active->label() }}.</p>
        @endif
        @if ($mode === \App\Enums\TimetableMode::Weekly)
            <p class="mt-2 text-sm">Weeks with no weekly timetable have no expected sessions. The repeating timetable is not used as a fallback.</p>
        @endif
    </x-filament::section>
    @if ($mode !== null)
        {{ $this->content }}
    @endif
</x-filament-panels::page>
