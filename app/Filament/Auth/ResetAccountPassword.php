<?php

namespace App\Filament\Auth;

use App\Rules\PasswordByteLength;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\Rules\Password;

class ResetAccountPassword extends ResetPassword
{
    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->rule(Password::min(10))
            ->rule(new PasswordByteLength);
    }
}
