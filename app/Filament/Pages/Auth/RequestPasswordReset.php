<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Password reset request: the same answer whether the email belongs to an administrator or not, so that the form
 * cannot be used to find out the login email. (The timing is already evened out by Filament with a timebox.)
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    protected function getFailureNotification(string $status): ?Notification
    {
        if ($status !== Password::INVALID_USER) {
            return parent::getFailureNotification($status);
        }

        // As after a link sent: the form is emptied too
        $this->form->fill();

        return $this->getSentNotification(Password::RESET_LINK_SENT);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title(__('admin.messages.password_reset_sent'))
            ->success();
    }
}
