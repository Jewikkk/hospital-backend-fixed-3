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

            // IP restriction check — enforced when setting Enabled
            $ipRestriction = Setting::where('setting_key', 'ip_restriction')->value('setting_value');
            if ($ipRestriction === 'Enabled') {
                $whitelist = Setting::where('setting_key', 'ip_whitelist')->value('setting_value');
                if ($whitelist) {
                    $allowed = array_map('trim', explode(',', $whitelist));
                    if (!in_array($request->ip(), $allowed, true) && $request->ip() !== '127.0.0.1' && $request->ip() !== '::1') {
                        Auth::logout();
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();
                        return redirect()->route('login')->withErrors(['email' => 'Access denied from this IP address.']);
                    }
                } else {
                    // Issue #50 Secure Design — fail CLOSED when enabled
                    // with an empty whitelist, except loopback (local admin
                    // recovery path so a misconfiguration cannot lock out
                    // the only session that can fix it).
                    \Illuminate\Support\Facades\Log::warning('IP restriction enabled but ip_whitelist empty', ['ip' => $request->ip(), 'user_id' => Auth::id()]);
                    if (! in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
                        Auth::logout();
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();

                        return redirect()->route('login')->withErrors(['email' => 'Access denied: IP restriction is enabled but no whitelist is configured.']);
                    }
                }
            }

            // Max concurrent sessions — enforce by pruning oldest DB sessions
            $maxSessions = (int)(Setting::where('setting_key', 'max_concurrent_sessions')->value('setting_value') ?? 3);
            if ($maxSessions > 0) {
                try {
                    $sessionCount = \DB::table('sessions')->where('user_id', Auth::id())->count();
                    if ($sessionCount > $maxSessions) {
                        // Keep only latest N sessions (by last_activity), delete oldest
                        $excess = $sessionCount - $maxSessions;
                        $oldIds = \DB::table('sessions')
                            ->where('user_id', Auth::id())
                            ->orderBy('last_activity', 'asc')
                            ->limit($excess)
                            ->pluck('id');
                        if ($oldIds->isNotEmpty()) {
                            \DB::table('sessions')->whereIn('id', $oldIds)->delete();
                        }
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Failed to enforce max_concurrent_sessions', ['error' => $e->getMessage()]);
                }
            }
        }
        return $next($request);
    }
}
