<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Issue #50 Secure Design — encrypt stored patient PII.
 *
 * Pairs with the `encrypted` casts on Patient::address and
 * Patient::emergency_contact. Encrypts via raw values (cast-independent)
 * so pre-existing plaintext rows don't throw DecryptException on first
 * read after the casts land. contact_number and email stay plaintext:
 * both are LIKE-searched by the EMR registry (EmrController) and
 * encrypted columns cannot be searched (blind index is future work).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('patients')->select(['id', 'address', 'emergency_contact'])->cursor() as $row) {
            $updates = [];
            foreach (['address', 'emergency_contact'] as $column) {
                $value = $row->{$column};
                if ($value !== null && $value !== '' && ! self::looksEncrypted($value)) {
                    $updates[$column] = Crypt::encryptString($value);
                }
            }
            if ($updates !== []) {
                DB::table('patients')->where('id', $row->id)->update($updates);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('patients')->select(['id', 'address', 'emergency_contact'])->cursor() as $row) {
            $updates = [];
            foreach (['address', 'emergency_contact'] as $column) {
                $value = $row->{$column};
                if ($value !== null && $value !== '' && self::looksEncrypted($value)) {
                    try {
                        $updates[$column] = Crypt::decryptString($value);
                    } catch (Throwable) {
                        // Leave undecryptable values (e.g. wrong APP_KEY) alone.
                    }
                }
            }
            if ($updates !== []) {
                DB::table('patients')->where('id', $row->id)->update($updates);
            }
        }
    }

    private static function looksEncrypted(string $value): bool
    {
        try {
            $decoded = json_decode(base64_decode($value, true) ?: '', true);
        } catch (Throwable) {
            return false;
        }

        return is_array($decoded) && isset($decoded['iv'], $decoded['value'], $decoded['mac']);
    }
};
