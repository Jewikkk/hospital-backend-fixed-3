<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\MfaEmailCode;
use App\Services\AppearanceSettings;
use App\Services\MfaService;
use App\Services\UserAppearanceSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the tabbed My Account center (Profile | Security | Appearance).
     */
    public function edit(Request $request): View
    {
        // MFA enrollment/management lives in Security tab — see
        // profile.partials.mfa-form. Tab defaults to profile.
        $tab = $request->query('tab', 'profile');
        if (! in_array($tab, ['profile', 'security', 'appearance'], true)) {
            $tab = 'profile';
        }
        // Unenrolled users under mandatory MFA land on security.
        $user = $request->user();
        if ($tab !== 'security' && MfaService::requiresMfa($user) && ! MfaService::hasEnabledMfa($user)) {
            $tab = 'security';
        }

        return view('profile.edit', array_merge(
            [
                'user' => $user,
                'tab' => $tab,
                'appearance' => UserAppearanceSettings::for($user),
            ],
            MfaService::viewData(
                $user,
                $request->session()->get('mfa:totp_secret'),
                $request->session()->pull('mfa:fresh_codes', []),
            ),
        ));
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $emailChanged = $request->user()->isDirty('email');
        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        // Pending email-OTP codes were addressed to the old inbox — drop
        // them so only codes sent to the new address verify.
        if ($emailChanged) {
            try {
                MfaEmailCode::where('user_id', $request->user()->id)->delete();
            } catch (\Throwable) {
            }
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Update per-user appearance overrides (null = follow System Settings).
     */
    public function updateAppearance(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme_pref' => ['nullable', 'in:Light,Dark,System Default'],
            'accent_pref' => ['nullable', 'in:#15803D,#2563EB,#7C5CFC,#D97706,#DC2626,#0AA6C9'],
            'font_pref' => ['nullable', 'in:Default,Large,Extra Large'],
            'density_pref' => ['nullable', 'in:Comfortable,Compact'],
            'sidebar_pref' => ['nullable', 'in:Expanded,Collapsed by default'],
            'reset' => ['nullable', 'in:1'],
        ]);

        $user = $request->user();
        if (($validated['reset'] ?? null) === '1') {
            $user->forceFill([
                'theme_pref' => null,
                'accent_pref' => null,
                'font_pref' => null,
                'density_pref' => null,
                'sidebar_pref' => null,
            ])->save();
        } else {
            $norm = fn (?string $v) => ($v === null || $v === '' ? null : $v);
            // Empty select = "System default" -> null.
            $user->forceFill([
                'theme_pref' => $norm($validated['theme_pref'] ?? null),
                'accent_pref' => $norm($validated['accent_pref'] ?? null),
                'font_pref' => $norm($validated['font_pref'] ?? null),
                'density_pref' => $norm($validated['density_pref'] ?? null),
                'sidebar_pref' => $norm($validated['sidebar_pref'] ?? null),
            ])->save();
        }

        AppearanceSettings::flushCache();

        return Redirect::route('profile.edit', ['tab' => 'appearance'])->with('status', 'appearance-updated');
    }

    /**
     * Self-deletion is disabled: accounts are managed by a System
     * Administrator (archive/restore). The route is kept so old links
     * fail closed with 403 instead of 404.
     */
    public function destroy(Request $request): RedirectResponse
    {
        abort(403, 'Account self-deletion is disabled. Please contact a System Administrator.');
    }
}
