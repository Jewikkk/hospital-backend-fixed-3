<?php

namespace App\Http\Middleware;

use App\Services\LocaleSettings;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;

/**
 * Applies System Settings > Localization + Appearance locale concerns to
 * every web request: PHP timezone (drives now()/Carbon), app + Carbon
 * locale (drives __() strings and diffForHumans like the bell), and the
 * configured first day of the week for Carbon week calculations.
 *
 * Never breaks the request: all settings reads fall back to seeder
 * defaults and every step is guarded.
 */
class ApplyDisplaySettings
{
    public function handle(Request $request, Closure $next): mixed
    {
        try {
            $tz = LocaleSettings::timezone();
            config(['app.timezone' => $tz]);
            date_default_timezone_set($tz);
        } catch (\Throwable $e) {
            // Fall through with the .env timezone.
        }

        try {
            $locale = LocaleSettings::locale();
            app()->setLocale($locale);
            Carbon::setLocale($locale);
        } catch (\Throwable $e) {
            // Fall through with the default locale.
        }

        // Carbon 3 derives week starts from locale; the admin's First Day
        // of Week is honored explicitly via LocaleSettings::startOfWeek().
        // Keep the legacy global setter for Carbon 2 runtimes when present.
        try {
            if (method_exists(Carbon::class, 'setWeekStartsAt')) {
                if (LocaleSettings::weekStartsMonday()) {
                    Carbon::setWeekStartsAt(Carbon::MONDAY);
                    Carbon::setWeekEndsAt(Carbon::SUNDAY);
                } else {
                    Carbon::setWeekStartsAt(Carbon::SUNDAY);
                    Carbon::setWeekEndsAt(Carbon::SATURDAY);
                }
            }
        } catch (\Throwable $e) {
            // Fall through with Carbon defaults.
        }

        return $next($request);
    }
}
