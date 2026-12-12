<?php

namespace App\Filament\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Profile';

    protected static ?string $navigationLabel = 'Account settings';

    protected static ?string $slug = 'account-settings';

    protected string $view = 'filament.pages.account-settings';

    public string $name = '';

    public string $email = '';

    public string $profilePassword = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();
        $panel = Filament::getCurrentPanel();

        return $user instanceof User && $panel !== null && $user->canAccessPanel($panel);
    }

    public function mount(): void
    {
        $user = $this->account();
        $this->name = $user->name;
        $this->email = $user->email;
    }

    public function saveProfile(): void
    {
        $user = $this->account();
        $this->name = trim($this->name);
        $this->email = strtolower(trim($this->email));
        $emailChanged = $this->email !== $user->email;

        try {
            $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            ]);
            if ($emailChanged) {
                $this->confirmPassword($user, $this->profilePassword, 'profilePassword');
                $user->email_verified_at = null;
            }
            $user->fill(['name' => $this->name, 'email' => $this->email])->save();
            Notification::make()->success()->title('Account details saved')->send();
        } finally {
            $this->reset('profilePassword');
        }
    }

    public function changePassword(): void
    {
        $user = $this->account();

        try {
            $this->validate([
                'newPassword' => ['required', 'string', 'max:72', 'confirmed', Password::min(10)],
            ], [], ['newPassword' => 'new password']);
            if (strlen($this->newPassword) > 72) {
                throw ValidationException::withMessages(['newPassword' => 'The new password may not exceed 72 bytes.']);
            }
            $this->confirmPassword($user, $this->currentPassword, 'currentPassword');
            if (Hash::check($this->newPassword, $user->getAuthPassword())) {
                throw ValidationException::withMessages(['newPassword' => 'Choose a password different from your current password.']);
            }

            $user->password = $this->newPassword;
            $user->setRememberToken(null);
            $user->save();
            Filament::auth()->setUser($user);
            if (request()->hasSession()) {
                request()->session()->regenerate(true);
                request()->session()->put('password_hash_'.Filament::getAuthGuard(), $user->getAuthPassword());
            }
            Notification::make()->success()->title('Password changed')->send();
        } finally {
            $this->reset('currentPassword', 'newPassword', 'newPassword_confirmation');
        }
    }

    private function account(): User
    {
        abort_unless(static::canAccess(), 403);

        return Filament::auth()->user();
    }

    private function confirmPassword(User $account, string $password, string $field): void
    {
        $key = 'studydesk:profile-password:'.$account->getKey();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => 'Too many attempts. Wait a minute and try again.']);
        }
        if ($password === '' || strlen($password) > 4096 || ! Hash::check($password, $account->getAuthPassword())) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([$field => 'Enter your correct current password.']);
        }

        RateLimiter::clear($key);
    }
}
