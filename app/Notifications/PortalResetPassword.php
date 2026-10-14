<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;

/**
 * Password reset for Patient Portal accounts.
 *
 * The stock notification links the staff password.reset route; this signs
 * portal.password.reset instead, on the patient broker's token.
 */
class PortalResetPassword extends BaseResetPassword
{
    protected function resetUrl($notifiable): string
    {
        return url(route('portal.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));
    }
}
