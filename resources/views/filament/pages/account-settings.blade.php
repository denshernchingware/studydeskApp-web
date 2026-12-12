<x-filament-panels::page>
    <div class="grid gap-6">
        <x-filament::section heading="Account details" description="Manage the name and email address on your StudyDesk account.">
            <form wire:submit="saveProfile" class="grid gap-4">
                <label for="account-name" class="font-medium">Name</label>
                <x-filament::input.wrapper :valid="! $errors->has('name')">
                    <x-filament::input id="account-name" type="text" wire:model="name" autocomplete="name" maxlength="255" required />
                </x-filament::input.wrapper>
                @error('name') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror

                <label for="account-email" class="font-medium">Email address</label>
                <x-filament::input.wrapper :valid="! $errors->has('email')">
                    <x-filament::input id="account-email" type="email" wire:model="email" autocomplete="email" maxlength="255" required />
                </x-filament::input.wrapper>
                @error('email') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror

                <label for="account-profile-password" class="font-medium">Current password (only if changing email)</label>
                <x-filament::input.wrapper :valid="! $errors->has('profilePassword')">
                    <x-filament::input id="account-profile-password" type="password" wire:model="profilePassword" autocomplete="current-password" />
                </x-filament::input.wrapper>
                @error('profilePassword') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror
                <div>
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="saveProfile">Save account details</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Change password" description="Choose a new password with at least 10 characters.">
            <form wire:submit="changePassword" class="grid gap-4">
                <label for="account-current-password" class="font-medium">Current password</label>
                <x-filament::input.wrapper :valid="! $errors->has('currentPassword')">
                    <x-filament::input id="account-current-password" type="password" wire:model="currentPassword" autocomplete="current-password" required />
                </x-filament::input.wrapper>
                @error('currentPassword') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror

                <label for="account-new-password" class="font-medium">New password</label>
                <x-filament::input.wrapper :valid="! $errors->has('newPassword')">
                    <x-filament::input id="account-new-password" type="password" wire:model="newPassword" autocomplete="new-password" minlength="10" maxlength="72" required />
                </x-filament::input.wrapper>
                @error('newPassword') <p role="alert" class="text-danger-600">{{ $message }}</p> @enderror

                <label for="account-confirm-password" class="font-medium">Confirm new password</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="account-confirm-password" type="password" wire:model="newPassword_confirmation" autocomplete="new-password" minlength="10" maxlength="72" required />
                </x-filament::input.wrapper>
                <div>
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="changePassword">Change password</x-filament::button>
                </div>
            </form>
        </x-filament::section>
    </div>
</x-filament-panels::page>
