<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;

class RequestAccountPasswordReset extends RequestPasswordReset
{
    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->trim()->maxLength(254);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title('Check your email')
            ->body('If an eligible account exists for that email, we’ll send a password reset link.')
            ->success();
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        $this->form->fill();

        return $this->getSentNotification($status);
    }
}
