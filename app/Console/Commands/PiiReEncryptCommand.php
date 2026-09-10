<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Re-encrypt patient PII after an APP_KEY rotation.
 *
 * Encrypted casts (patients.address, patients.emergency_contact) are bound
 * to the key that wrote them — rotating APP_KEY without re-encrypting
 * breaks every existing row with "The MAC is invalid." Procedure:
 *
 *   1. php artisan pii:re-encrypt --old-key="base64:<previous key>"
 *      (while .env still holds the OLD key — verifies readability first)
 *   2. Set the NEW key in .env, php artisan config:clear
 *   3. php artisan pii:re-encrypt --old-key="base64:<previous key>" again
 *      (now decrypts with old key, writes with new key)
 *
 * Raw queries are used throughout: Eloquent's encrypted casts would try to
 * decrypt broken values during save and throw.
 */
class PiiReEncryptCommand extends Command
{
    protected $signature = 'pii:re-encrypt
        {--old-key= : Previous APP_KEY (base64:... or raw 32B) used to decrypt}
        {--dry-run : Count only, write nothing}';

    protected $description = 'Re-encrypt patient PII columns with the current APP_KEY';

    public function handle(): int
    {
        $oldKeyOption = (string) ($this->option('old-key') ?? '');
        $old = $oldKeyOption !== '' ? $this->makeEncrypter($oldKeyOption, 'old') : null;
        if ($oldKeyOption !== '' && $old === null) {
            return self::FAILURE;
        }

        $columns = ['address', 'emergency_contact'];
        $readable = 0;
        $unreadable = 0;
        $rows = DB::table('patients')->select(array_merge(['id', 'patient_no'], $columns))->get();
        $this->info("Patients: {$rows->count()}");

        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $value = $row->{$column};
                if ($value === null || $value === '') {
                    continue;
                }
                try {
                    // Decrypt with old key when given (rotation step 3),
                    // else with current key (verify / no-op check).
                    $plain = $old ? $old->decryptString($value) : Crypt::decryptString($value);
                    $readable++;
                    if (! $this->option('dry-run')) {
                        DB::table('patients')->where('id', $row->id)->update([
                            $column => Crypt::encryptString($plain),
                            'updated_at' => now(),
                        ]);
                    }
                } catch (\Throwable $e) {
                    $unreadable++;
                    $this->warn("Cannot decrypt patients.id={$row->id} ({$row->patient_no}).{$column}: {$e->getMessage()}");
                }
            }
        }

        $mode = $this->option('dry-run') ? ' (dry-run, nothing written)' : '';
        $this->info("Readable: {$readable}, unreadable: {$unreadable}{$mode}.");

        return $unreadable > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function makeEncrypter(string $key, string $label): ?Encrypter
    {
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if ($raw === false || strlen($raw) !== 32) {
            $this->error("Invalid --{$label}-key: expected base64: + 32 bytes.");

            return null;
        }

        return new Encrypter($raw, config('app.cipher', 'AES-256-CBC'));
    }
}
