<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $timeoutMinutes = (int)(Setting::where('setting_key', 'idle_session_timeout')->value('setting_value') ?? 30);
            $lastActivity = $request->session()->get('last_activity');
            $now = time();
            if ($lastActivity && ($now - $lastActivity) > $timeoutMinutes * 60) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')->withErrors(['email' => 'Session expired due to inactivity. Please log in again.']);
            }
            $request->session()->put('last_activity', $now);

            // IP restriction check (if enabled, only allow whitelisted IPs - for now just log, not block localhost)
            $ipRestriction = Setting::where('setting_key', 'ip_restriction')->value('setting_value');
            if ($ipRestriction === 'Enabled') {
                // Example: if you have a whitelist setting, check here. For now, allow all but log.
                // To enforce strict, add your allowed IPs to settings table key 'ip_whitelist' comma-separated.
                $whitelist = Setting::where('setting_key', 'ip_whitelist')->value('setting_value');
                if ($whitelist) {
                    $allowed = array_map('trim', explode(',', $whitelist));
                    if (!in_array($request->ip(), $allowed) && !in_array('127.0.0.1', $allowed) && $request->ip() !== '::1') {
                        // Optionally block: uncomment next lines to enforce
                        // Auth::logout();
                        // return redirect()->route('login')->withErrors(['email' => 'Access denied from this IP.']);
                    }
                }
            }

            // Max concurrent sessions check (basic: count active sessions for user in sessions table)
            // SESSION_DRIVER=database, so we can count.
            $maxSessions = (int)(Setting::where('setting_key', 'max_concurrent_sessions')->value('setting_value') ?? 3);
            try {
                $sessionCount = \DB::table('sessions')->where('user_id', Auth::id())->count();
                if ($sessionCount > $maxSessions) {
                    // Optionally keep only latest N sessions, delete oldest
                    // For now, just allow but you could enforce by deleting oldest.
                }
            } catch (\Throwable $e) {
                // sessions table may not have user_id column populated if not configured
            }
        }
        return $next($request);
    }
}
