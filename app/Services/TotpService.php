<?php

namespace App\Services;

/**
 * Minimal RFC 6238 TOTP implementation (SHA-1, 30s step, 6 digits).
 *
 * No external packages: secrets are 20 random bytes Base32-encoded,
 * compatible with Google/Microsoft Authenticator via the otpauth:// URI.
 */
class TotpService
{
    public const STEP = 30;

    public const DIGITS = 6;

    /** Allow ±1 time step for clock skew. */
    public const WINDOW = 1;

    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    public static function otpauthUrl(string $label, string $secret, ?string $issuer = null): string
    {
        $issuer ??= (string) config('app.name', 'HIMS');
        $query = http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::STEP,
        ]);

        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($label).'?'.$query;
    }

    public static function verify(string $secret, string $code, ?int $now = null): bool
    {
        $code = trim($code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $key = self::base32Decode($secret);
        if ($key === false || $key === '') {
            return false;
        }

        $now ??= time();
        $counter = (int) floor($now / self::STEP);

        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            if (hash_equals(self::hotp($key, $counter + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    /** Current code (used by tests — never expose to users). */
    public static function currentCode(string $secret, ?int $now = null): string
    {
        $key = self::base32Decode($secret);
        $counter = (int) floor(($now ?? time()) / self::STEP);

        return self::hotp($key, $counter);
    }

    private static function hotp(string $key, int $counter): string
    {
        // 8-byte big-endian counter.
        $counterBytes = pack('N2', $counter >> 32, $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $counterBytes, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $out = '';
        foreach (str_split($data) as $char) {
            $buffer = ($buffer << 8) | ord($char);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= $alphabet[($buffer >> $bits) & 31];
            }
        }
        if ($bits > 0) {
            $out .= $alphabet[($buffer << (5 - $bits)) & 31];
        }

        return $out;
    }

    public static function base32Decode(string $input): string|false
    {
        $input = strtoupper(rtrim($input, '='));
        if ($input === '' || preg_match('/[^A-Z2-7]/', $input)) {
            return false;
        }
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $buffer = 0;
        $bits = 0;
        $out = '';
        foreach (str_split($input) as $char) {
            $buffer = ($buffer << 5) | strpos($alphabet, $char);
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $out;
    }
}
