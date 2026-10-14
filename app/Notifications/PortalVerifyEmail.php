<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Support\Facades\URL;

/**
 * Email verification for Patient Portal accounts.
 *
 * The stock VerifyEmail notification signs the staff
 * verification.verify route; a portal account following that link would
 * hit staff auth. This signs portal.verification.verify instead.
 */
class PortalVerifyEmail extends BaseVerifyEmail
{
    protected function verificationUrl($notifiable): string
    {
        return URL::temporarySignedRoute(
            'portal.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]
        );
    }
}
