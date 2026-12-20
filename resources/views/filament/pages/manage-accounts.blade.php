<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-users">
        <x-slot name="heading">Total users</x-slot>

        <p class="text-xl font-semibold" data-testid="total-users">{{ number_format($this->totalUsers()) }}</p>
    </x-filament::section>

    <p>Manage StudyDesk accounts here. Blocking an account does not delete its study records.</p>
    {{ $this->table }}
</x-filament-panels::page>
