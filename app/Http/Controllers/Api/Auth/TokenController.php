<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Issues/revokes Sanctum personal access tokens for machine-to-machine
 * or mobile clients. Kept separate from the web session login so the
 * two auth flows (cookie-based Blade UI vs bearer-token API) don't
 * share code paths that could accidentally weaken either one.
 */
class TokenController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $throttleKey = strtolower($request->string('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Too many login attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ]);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['This account is not active. Contact a System Administrator.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        $permissions = User::PERMISSIONS[$user->role] ?? [];
        $accessibleModules = array_keys(array_filter($permissions, fn ($level) => $level !== User::NONE));

        $token = $user->createToken(
            $request->device_name,
            ['module:'.implode(',', $accessibleModules)]
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'role' => $user->role,
            'permissions' => $permissions,
        ]);
    }

    public function destroy(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Token revoked.']);
    }
}
