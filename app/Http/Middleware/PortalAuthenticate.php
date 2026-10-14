<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate as BaseAuthenticate;
use Illuminate\Http\Request;

/**
 * Patient-guard authentication.
 *
 * The stock `auth` middleware sends guests to the staff login; portal
 * guests belong on the portal login instead.
 */
class PortalAuthenticate extends BaseAuthenticate
{
    protected function redirectTo(Request $request): ?string
    {
        if (! $request->expectsJson()) {
            return route('portal.login');
        }

        return null;
    }
}
