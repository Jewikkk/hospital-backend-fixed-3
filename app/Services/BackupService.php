<?php

namespace App\Services;

use App\Models\BackupSchedule;
use ZipArchive;

/**
 * Local-encrypted backup helpers (AES-256 ZIP, hospital policy).
 *
 * Key lives in BACKUP_ENCRYPTION_KEY (base64 32B, vaulted) — deliberately
 * separate from APP_KEY so app-key rotation never orphans backups.
 */
class BackupService
{
    public const ALGORITHM = 'zip-aes-256';

    /**
     * Raw binary key or null when not configured.
     */
    public static function rawKey(): ?string
    {
        $configured = (string) (config('backup.key') ?? '');
        if ($configured === '') {
            return null;
        }
        $b64 = str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured;
        $raw = base64_decode($b64, true);

        return $raw !== false && strlen($raw) >= 16 ? $raw : null;
    }

    public static function requireKey(): string
    {
        // ZipArchive::setPassword takes the printable password, not raw bytes.
        $configured = (string) (config('backup.key') ?? '');
        if ($configured === '') {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY is not configured. Generate one: php -r "echo \'base64:\'.base64_encode(random_bytes(32)).PHP_EOL;"');
        }

        return str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured;
    }

    public static function supportsEncryption(): bool
    {
        return defined(ZipArchive::class.'::EM_AES_256')
            && method_exists(ZipArchive::class, 'setEncryptionName');
    }

    /**
     * Apply AES-256 to one entry inside an open archive.
     *
     * @throws \RuntimeException when the PHP/libzip build lacks AES support.
     */
    public static function encryptEntry(ZipArchive $zip, string $internalName, ?string $password = null): void
    {
        if (! self::supportsEncryption()) {
            throw new \RuntimeException('Encrypted backups require PHP with libzip AES-256 support (ZipArchive::EM_AES_256).');
        }
        $password ??= self::requireKey();
        if (! $zip->setEncryptionName($internalName, ZipArchive::EM_AES_256, $password)) {
            throw new \RuntimeException("Could not enable AES-256 encryption for {$internalName}.");
        }
    }

    public static function retentionDays(): int
    {
        try {
            $scheduled = (int) (BackupSchedule::where('status', 'Active')->min('retention_days') ?? 0);
            if ($scheduled > 0) {
                return $scheduled;
            }
        } catch (\Throwable) {
            // Table may not exist yet (fresh install) — fall through to config.
        }

        return max(1, (int) config('backup.retention_days', 30));
    }

    public static function checksum(string $path): string
    {
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new \RuntimeException("Could not checksum {$path}.");
        }

        return $hash;
    }
}
