<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Validation\Rules\Password;

class PasswordPolicy
{
    public static function rules(): array
    {
        $settings = Setting::pluck('setting_value', 'setting_key')->toArray();
        $min = (int) ($settings['password_min_length'] ?? 8);
        $requireUpper = ($settings['password_require_uppercase'] ?? '1') === '1';
        $requireLower = ($settings['password_require_lowercase'] ?? '1') === '1';
        $requireNumbers = ($settings['password_require_numbers'] ?? '1') === '1';
        $requireSpecial = ($settings['password_require_special'] ?? '1') === '1';

        $rule = Password::min($min);
        if ($requireUpper) {
            $rule->letters()->mixedCase();
        } elseif ($requireLower) {
            $rule->letters();
        }
        // Password::letters() already requires letters, mixedCase requires both
        if ($requireNumbers) {
            $rule->numbers();
        }
        if ($requireSpecial) {
            $rule->symbols();
        }
        // If no specific requirements, use defaults
        $rule->uncompromised();

        return ['required', 'string', 'confirmed', $rule];
    }

    public static function message(): string
    {
        $settings = Setting::pluck('setting_value', 'setting_key')->toArray();
        $parts = [];
        $parts[] = 'at least '.($settings['password_min_length'] ?? 8).' characters';
        if (($settings['password_require_uppercase'] ?? '1') === '1') {
            $parts[] = 'uppercase letter';
        }
        if (($settings['password_require_lowercase'] ?? '1') === '1') {
            $parts[] = 'lowercase letter';
        }
        if (($settings['password_require_numbers'] ?? '1') === '1') {
            $parts[] = 'number';
        }
        if (($settings['password_require_special'] ?? '1') === '1') {
            $parts[] = 'special character';
        }

        return 'Password must contain '.implode(', ', $parts).'.';
    }
}
