<?php

namespace App\Http\Middleware;

use App\Services\MaintenanceSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Soft maintenance gate driven by System Settings > System Maintenance.
 *
 * When Maintenance Mode is ON, everyone except users who can edit the
 * admin module gets a 503 page showing the configured window + message.
 * Auth routes stay reachable so admins can still sign in; admins keep
 * full access so they can switch maintenance back off.
 */
class EnsureNotInMaintenance
{
    /** Routes that must stay reachable during maintenance. */
    protected const ALWAYS_ALLOWED = [
        'login', 'register', 'logout',
        'password.request', 'password.email', 'password.reset', 'password.store', 'password.confirm', 'password.update',
        'verification.notice', 'verification.verify', 'verification.send',
        'up',
    ];

    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $inMaintenance = MaintenanceSettings::maintenanceMode();
        } catch (\Throwable $e) {
            $inMaintenance = false;
        }

        if (! $inMaintenance) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();
        if (in_array($routeName, self::ALWAYS_ALLOWED, true)) {
            return $next($request);
        }

        try {
            $user = $request->user();
            if ($user && $user->canEditModule('admin')) {
                return $next($request);
            }
        } catch (\Throwable $e) {
            // Fall through to the 503 page.
        }

        return response()->view('errors.maintenance', [
            'message' => MaintenanceSettings::maintenanceMessage(),
            'window' => MaintenanceSettings::scheduledWindow(),
        ], Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
