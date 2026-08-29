<?php

namespace App\Providers;

use App\Models\ActivityLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Request;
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
        // @canEdit('billing') ... @endcanEdit — hides create/edit/approve/
        // delete controls for roles with Read-only access to a module,
        // per the Role Permission Matrix. Read-vs-Full only differs
        // within a module you can already access at all (module-level
        // block/allow is handled by EnsureUserCanAccessModule).
        Blade::if('canEdit', function (string $module) {
            return auth()->check() && auth()->user()->canEditModule($module);
        });

        // Helper to turn raw User-Agent (always starts with "Mozilla/5.0...") into friendly "Chrome 125 on Windows 11"
        $formatDevice = function (?string $ua): string {
            if (!$ua) return 'Unknown device';
            $ua = trim($ua);
            // Browser
            $browser = 'Unknown Browser';
            $version = '';
            if (preg_match('/Edg\/([\d\.]+)/i', $ua, $m)) { $browser = 'Edge'; $version = explode('.', $m[1])[0]; }
            elseif (preg_match('/Chrome\/([\d\.]+)/i', $ua, $m) && !str_contains($ua, 'Chromium')) { $browser = 'Chrome'; $version = explode('.', $m[1])[0]; }
            elseif (preg_match('/Firefox\/([\d\.]+)/i', $ua, $m)) { $browser = 'Firefox'; $version = explode('.', $m[1])[0]; }
            elseif (preg_match('/Version\/([\d\.]+).*Safari/i', $ua, $m)) { $browser = 'Safari'; $version = explode('.', $m[1])[0]; }
            elseif (str_contains(strtolower($ua), 'safari') && !str_contains(strtolower($ua), 'chrome')) { $browser = 'Safari'; }
            // OS
            $os = 'Unknown OS';
            if (preg_match('/Windows NT 10\.0/i', $ua)) $os = 'Windows 11/10';
            elseif (preg_match('/Windows NT 6\.3/i', $ua)) $os = 'Windows 8.1';
            elseif (preg_match('/Windows NT 6\.1/i', $ua)) $os = 'Windows 7';
            elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) $os = 'macOS '.str_replace('_','.', $m[1]);
            elseif (preg_match('/Android ([\d\.]+)/i', $ua, $m)) $os = 'Android '.$m[1];
            elseif (preg_match('/iPhone OS ([\d_]+)/i', $ua, $m)) $os = 'iOS '.str_replace('_','.', $m[1]);
            elseif (preg_match('/iPad.*OS ([\d_]+)/i', $ua, $m)) $os = 'iPadOS '.str_replace('_','.', $m[1]);
            elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';
            if ($version !== '') return "$browser $version on $os";
            return "$browser on $os";
        };

        // Record every successful login in activity_logs with full details
        Event::listen(Login::class, function (Login $event) use ($formatDevice) {
            try {
                $user = $event->user;
                $request = Request::instance();
                // Update last_login_at without firing extra events
                if (method_exists($user, 'forceFill')) {
                    $user->forceFill(['last_login_at' => now()])->saveQuietly();
                }
                $rawUa = $request?->userAgent();
                ActivityLog::create([
                    'user' => $user->name ?? $user->email,
                    'action' => 'User logged in',
                    'module' => 'Authentication',
                    'details' => json_encode([
                        'email' => $user->email,
                        'role' => $user->role ?? null,
                        'emp_id' => $user->emp_id ?? null,
                        'login_at' => now()->format('M d, Y h:i A'),
                    ]),
                    'ip_address' => $request?->ip(),
                    'device' => $formatDevice($rawUa),
                    'severity' => 'Info',
                    'status' => 'Success',
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to record login activity', ['error' => $e->getMessage()]);
            }
        });

        // Record every failed login attempt
        Event::listen(Failed::class, function (Failed $event) use ($formatDevice) {
            try {
                $request = Request::instance();
                $email = $event->credentials['email'] ?? $request?->input('email') ?? 'unknown';
                // Try to resolve user name if exists
                $userName = $email;
                try {
                    $u = \App\Models\User::where('email', $email)->first();
                    if ($u) $userName = $u->name;
                } catch (\Throwable $ignored) {}
                $rawUa = $request?->userAgent();
                ActivityLog::create([
                    'user' => $userName,
                    'action' => 'Failed login attempt',
                    'module' => 'Authentication',
                    'details' => json_encode([
                        'email' => $email,
                        'attempted_at' => now()->format('M d, Y h:i A'),
                    ]),
                    'ip_address' => $request?->ip(),
                    'device' => $formatDevice($rawUa),
                    'severity' => 'Warning',
                    'status' => 'Failed',
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to record failed-login activity', ['error' => $e->getMessage()]);
            }
        });

        Event::listen(Logout::class, function (Logout $event) use ($formatDevice) {
            try {
                $user = $event->user;
                if (!$user) return;
                $request = Request::instance();
                $rawUa = $request?->userAgent();
                ActivityLog::create([
                    'user' => $user->name ?? $user->email,
                    'action' => 'User logged out',
                    'module' => 'Authentication',
                    'details' => json_encode([
                        'email' => $user->email,
                        'logout_at' => now()->format('M d, Y h:i A'),
                    ]),
                    'ip_address' => $request?->ip(),
                    'device' => $formatDevice($rawUa),
                    'severity' => 'Info',
                    'status' => 'Success',
                    'logged_at' => now(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed to record logout activity', ['error' => $e->getMessage()]);
            }
        });
    }
}
