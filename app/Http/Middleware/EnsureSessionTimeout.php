<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionTimeout
{
    /**
     * Issue #50 close-out: shared IP allowlist check (web + API).
     * Supports exact IPs and CIDR ranges. Fail-closed when enabled with
     * empty whitelist, except loopback recovery path.
     */
    public static function ipAllowed(\Illuminate\Http\Request $request): bool
    {
        $ipRestriction = Setting::where('setting_key', 'ip_restriction')->value('setting_value');
        if ($ipRestriction !== 'Enabled') {
            return true;
        }

        $ip = $request->ip();
        $whitelist = Setting::where('setting_key', 'ip_whitelist')->value('setting_value');
        if ($whitelist) {
            $allowed = array_map('trim', explode(',', (string) $whitelist));
            foreach ($allowed as $entry) {
                if ($entry === '') {
                    continue;
                }
                if (str_contains($entry, '/') ? self::ipInCidr($ip, $entry) : hash_equals($entry, $ip)) {
                    return true;
                }
            }

            // Loopback recovery path (see below).
            return in_array($ip, ['127.0.0.1', '::1'], true);
        }

        \Illuminate\Support\Facades\Log::warning('IP restriction enabled but ip_whitelist empty', ['ip' => $ip, 'user_id' => \Illuminate\Support\Facades\Auth::id()]);

        return in_array($ip, ['127.0.0.1', '::1'], true);
    }

    private static function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        if ($subnet === null || $bits === null || ! filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $bits = (int) $bits;
        if ($bits < 0 || $bits > 32) {
            return false;
        }
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits));

        return (ip2long($ip) & $mask) === (ip2long($subnet) & $mask);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            // The notification bell fetches every 30 seconds from any open tab.
            // That is the browser checking a counter, not a person doing
            // something, so it must not count as activity: otherwise a session
            // on an unattended ward workstation stays alive forever, which is
            // precisely what an idle timeout is for.
            //
            // Skipping it entirely (rather than only the check) also means the
            // expiry lands on the next genuine action, so somebody returning to
            // a tab is told why they are back at the login screen - instead of
            // the session quietly dying under a background fetch they never saw.
            if (! $request->routeIs('notifications.live')) {
                // Default 2 minutes when the setting row is missing. Clinical systems
                // are shared workstations: an unlocked session left behind at a
                // nurses' station is a patient-privacy exposure, so the safe answer
                // to "no configuration" is the short one, not a forgiving default.
                $timeoutMinutes = (int)(Setting::where('setting_key', 'idle_session_timeout')->value('setting_value') ?? 2);
                $lastActivity = $request->session()->get('last_activity');
                $now = time();
                if ($lastActivity && ($now - $lastActivity) > $timeoutMinutes * 60) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return redirect()->route('login')->withErrors(['email' => 'Session expired due to inactivity. Please log in again.']);
                }
                $request->session()->put('last_activity', $now);
            }

            // IP restriction check — enforced when setting Enabled
            if (! self::ipAllowed($request)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['email' => 'Access denied from this IP address.']);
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
