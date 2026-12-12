<x-filament-panels::page>
    @if ($examPlanVisible)
        <x-filament::section heading="Exam study plan">
            @include('filament.pages.exam-study-plan', ['plan' => $examPlan])
        </x-filament::section>
    @endif

    {{ $this->content }}
</x-filament-panels::page>
