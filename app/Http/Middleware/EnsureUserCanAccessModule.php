<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the Role Permission Matrix (Security & Administration >
 * Users & Roles) for a module: emr, billing, claims, analytics, admin.
 * A role with 'none' for the module is blocked entirely (403). A role
 * with 'read' or 'full' is let through, and the resolved level is
 * shared with the controller/view via the `module_access` request
 * attribute (and a `$moduleAccess` view variable) so templates can hide
 * create/edit/approve/delete affordances for read-only roles without
 * duplicating the matrix in Blade.
 *
 * Usage in routes: ->middleware('module:billing')
 */
class EnsureUserCanAccessModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        // Issue #50 close-out: API has no session.timeout, so enforce IP
        // restriction here too (covers web + api). Web gets double-checked
        // idempotently; API returns 403 JSON via shouldRenderJsonWhen.
        if ($request->user() && ! EnsureSessionTimeout::ipAllowed($request)) {
            abort(403, 'Access denied from this IP address.');
        }

        $user = $request->user();
        $level = $user?->moduleAccess($module) ?? \App\Models\User::NONE;

        abort_if($level === \App\Models\User::NONE, 403, 'You do not have access to this module.');

        $request->attributes->set('module_access', $level);
        $request->attributes->set('module_slug', $module);
        view()->share('moduleAccess', $level);
        view()->share('canEditModule', $level === \App\Models\User::FULL);

        return $next($request);
    }
}
