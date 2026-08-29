<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // SECURITY: role/status are set explicitly here, never via mass
        // assignment or the users table's column defaults. A freshly
        // self-registered account must not be able to reach any clinical,
        // billing, claims, or admin module until a Hospital/System
        // Administrator reviews it and assigns a real role in
        // Users & Roles. Previously the `role` column defaulted to
        // 'Physician' and `status` to 'Active', so anyone who registered
        // got full clinical-staff access immediately — that is the bug
        // this fixes.
        $user->forceFill([
            'role' => 'Unassigned',
            'status' => 'Pending',
        ])->save();

        try {
            event(new Registered($user));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Registered event mail failed (user still created)', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);
            // Do NOT fail registration if mail fails — user can use Resend button
        }

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}
