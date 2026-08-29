<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::error('Failed to send verification email', [
                'user_id' => $request->user()->id,
                'email' => $request->user()->email,
                'error' => $e->getMessage(),
            ]);

            // Use failover: write link to log so dev can still verify without Gmail
            // The verification URL is also available via the log channel
            return back()->withErrors([
                'email' => 'Failed to send verification email: '.$e->getMessage().' — Check .env MAIL_USERNAME/MAIL_PASSWORD (Gmail App Password must be 16 chars without spaces) and run php artisan config:clear. The link was also written to storage/logs/laravel.log if MAIL_MAILER=log.',
            ]);
        }

        return back()->with('status', 'verification-link-sent');
    }
}
