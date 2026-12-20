<?php

namespace App\Filament\Auth;

use App\Models\User;
use App\Rules\PasswordByteLength;
use Closure;
use Filament\Auth\Pages\Register;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class RegisterStudent extends Register
{
    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->autocomplete('email')
            ->autofocus()
            ->maxLength(254)
            ->mutateStateForValidationUsing(self::normalizeEmail(...))
            ->dehydrateStateUsing(self::normalizeEmail(...))
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value)) {
                    return;
                }

                $email = self::normalizeEmail($value);
                if (in_array($email, config('studydesk.admin_emails', []), true)
                    || User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    $fail('This email cannot be registered. If you already have an account, sign in or reset your password.');
                }
            });
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->autocomplete('new-password')
            ->rule(Password::min(10))
            ->rule(new PasswordByteLength);
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return parent::getPasswordConfirmationFormComponent()->autocomplete('new-password');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        try {
            return User::query()->create([
                'name' => Str::before($data['email'], '@'),
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.email' => 'This email cannot be registered. If you already have an account, sign in or reset your password.']);
        }
    }

    private static function normalizeEmail(?string $state): string
    {
        return Str::lower(trim($state ?? ''));
    }
}
