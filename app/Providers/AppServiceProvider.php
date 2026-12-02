<?php

namespace App\Providers;

use App\Bootstrap\ProductionPosture;
use App\Models\Claim;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Observers\ClaimObserver;
use App\Observers\InvoiceObserver;
use App\Observers\PatientObserver;
use App\Observers\UserObserver;
use App\Services\AuditLogger;
use App\Services\SecuritySettings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Production transport guard: force HTTPS URLs when served behind
        // the Nginx TLS terminator (requires TrustProxies, see bootstrap).
        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        // Panel correction: verification links expire in a short, configurable
        // window (2 minutes by default). The callback is resolved when the
        // notification is built, so it sees the current System Settings value
        // without forcing a DB read during application boot.
        VerifyEmail::createUrlUsing(function ($notifiable) {
            return URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(SecuritySettings::emailVerificationExpiryMinutes()),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );
        });

        // Fail fast on insecure prod posture (root DB user, non-secure cookies).
        // Deliberately skipped while the image is being built — see the class
        // docblock; an image is compiled before the runtime secrets exist, so
        // these would fail every build against config defaults rather than
        // against anything real.
        (new ProductionPosture)->enforce();

        // Catch mass-assignment / N+1 mistakes early in non-prod.
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
        Model::preventLazyLoading(! app()->isProduction());

        // Observer coverage so CRUD can never silently skip the audit trail.
        User::observe(UserObserver::class);
        Patient::observe(PatientObserver::class);
        Invoice::observe(InvoiceObserver::class);
        Claim::observe(ClaimObserver::class);

        // Route-model binding for invoices must resolve drafts.
        //
        // Invoice carries a global scope that hides Draft rows, because a draft
        // is not money and must stay out of every balance and KPI. But the
        // routes that operate on a draft - show, adjust, finalize, void - are
        // exactly the routes whose implicit binding would 404 before the
        // controller ever ran. Binding here means one place decides drafts are
        // resolvable, instead of each controller remembering to re-query.
        //
        // This widens nothing that matters: every other status is unaffected by
        // the scope, and only superseded drafts can be discarded (the stay's
        // sole current draft and every finalized invoice are rejected by
        // ArchiveEligibility), so no path that must reject a draft is opened
        // up by making it bindable.
        Route::bind('invoice', function ($value) {
            $query = Invoice::withDrafts();

            // Honour the route's own ->withTrashed(). Without this the custom
            // binder would silently drop soft-deleted support that the archive
            // and restore routes depend on, because a custom binder replaces
            // Laravel's rather than wrapping it.
            if (Route::current()?->allowsTrashedBindings()) {
                $query->withTrashed();
            }

            return $query->find($value)
                ?? throw new ModelNotFoundException(
                    'No invoice matches that id. Note that voided invoices live in Billing → Archive.'
                );
        });

        // @canEdit('billing') ... @endcanEdit — hides create/edit/approve/
        // delete controls for roles with Read-only access to a module,
        // per the Role Permission Matrix. Read-vs-Full only differs
        // within a module you can already access at all (module-level
        // block/allow is handled by EnsureUserCanAccessModule).
        Blade::if('canEdit', function (string $module) {
            return auth()->check() && auth()->user()->canEditModule($module);
        });

        // Static assets are versioned through vasset() - see app/helpers.php. There is
        // deliberately no Blade directive for it: a directive must be used outside
        // the echo braces, and every call site is inside them, so the directive
        // form compiled to a nested echo and broke all 46 views it touched.
        // (Note for whoever edits this comment: a literal close tag inside a
        // line comment ends PHP mode. That is not a typo, it happened here.)

        // Record every successful login in activity_logs with full details
        Event::listen(Login::class, function (Login $event) {
            try {
                $user = $event->user;
                // Update last_login_at without firing extra events
                // (saveQuietly skips observers so this never self-logs).
                // Only staff User rows have this column. Portal logins
                // authenticate a PatientAccount, whose table has no
                // last_login_at — writing it there throws and, because the
                // exception is caught below, would also skip the audit log.
                if ($user instanceof User) {
                    $user->forceFill(['last_login_at' => now()])->saveQuietly();
                }
                AuditLogger::log('User logged in', 'Authentication', [
                    'email' => $user->email,
                    'role' => $user->role ?? null,
                    'emp_id' => $user->emp_id ?? null,
                    'login_at' => now()->format('M d, Y h:i A'),
                ], 'Info', 'Success', $user);
            } catch (\Throwable $e) {
                Log::warning('Failed to record login activity', ['error' => $e->getMessage()]);
            }
        });

        // Record every failed login attempt
        Event::listen(Failed::class, function (Failed $event) {
            try {
                $request = Request::instance();
                $email = $event->credentials['email'] ?? $request?->input('email') ?? 'unknown';
                $resolved = null;
                try {
                    $resolved = User::where('email', $email)->first();
                } catch (\Throwable $ignored) {
                }
                AuditLogger::log('Failed login attempt', 'Authentication', [
                    'email' => $email,
                    'attempted_at' => now()->format('M d, Y h:i A'),
                ], 'Warning', 'Failed', $resolved);
            } catch (\Throwable $e) {
                Log::warning('Failed to record failed-login activity', ['error' => $e->getMessage()]);
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            try {
                $user = $event->user;
                if (! $user) {
                    return;
                }
                AuditLogger::log('User logged out', 'Authentication', [
                    'email' => $user->email,
                    'logout_at' => now()->format('M d, Y h:i A'),
                ], 'Info', 'Success', $user);
            } catch (\Throwable $e) {
                Log::warning('Failed to record logout activity', ['error' => $e->getMessage()]);
            }
        });

        // Flood guard for the unauthenticated auth endpoints (login, MFA
        // challenge, resend, password reset, register).
        //
        // These routes used to carry throttle:5,1. For a guest that middleware
        // keys on the IP alone and counts every request, including successful
        // ones, so on one hospital network - every workstation behind the same
        // gateway - six staff signing in during the same minute meant the sixth
        // was answered with a bare "429 Too Many Requests" page before any
        // application code ran. It was a per-IP limit doing a per-account job.
        //
        // The per-account protection already exists, and it explains itself:
        // LoginRequest keys on email + IP and returns trans('auth.throttle'),
        // MfaChallengeController keys on the pending user and says how many
        // seconds to wait, EmailOtpService allows one code per user per minute.
        // Those are the real limits.
        //
        // So this is deliberately loose: its only job is to stop a script
        // hammering the endpoints. Anything near a shift-change login volume
        // must get through, or the limit becomes a denial of service against
        // the hospital's own staff.
        // Fully qualified: the file already imports the Request *facade*, which
        // is a different class from the request instance a limiter receives.
        RateLimiter::for('auth-flood', function (\Illuminate\Http\Request $request) {
            return Limit::perMinute(30)->by('auth-flood|'.$request->ip());
        });
    }
}
