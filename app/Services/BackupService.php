<?php

namespace App\Services;

use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Local-encrypted backup helpers (AES-256 ZIP, hospital policy).
 *
 * Key lives in BACKUP_ENCRYPTION_KEY (base64 32B, vaulted) — deliberately
 * separate from APP_KEY so app-key rotation never orphans backups.
 *
 * This class also owns where a backup lives and whether it still exists, because
 * three separate consumers (create, download, prune) used to answer those
 * questions independently and could disagree. A row recorded storage_path that
 * nothing ever read, while every consumer rebuilt a path from the display name —
 * which is how a row and its file drifted apart and downloads came back empty.
 */
class BackupService
{
    public const ALGORITHM = 'zip-aes-256';

    /**
     * Where backup archives are written and read from.
     *
     * Single source of truth so setting BACKUP_DIR cannot make writes and reads
     * disagree, which it did: the writer honoured this config value while
     * download and restore hardcoded storage_path('backups').
     */
    public static function dir(): string
    {
        return rtrim((string) config('backup.dir', storage_path('backups')), '\\/');
    }

    /**
     * Directories holding user-uploaded files, which belong in a backup.
     *
     * The archive used to include storage/app/public, which does not exist in
     * this application. Every upload lands under storage/app/private, the root of
     * the `local` disk, so no uploaded file was ever in any backup and a restore
     * would silently lose all of them.
     *
     * @return array<string,string> label => absolute path
     */
    public static function uploadDirectories(): array
    {
        $directories = [];

        foreach (['public', 'private'] as $leaf) {
            $path = storage_path("app/{$leaf}");
            if (File::isDirectory($path)) {
                $directories[$leaf] = $path;
            }
        }

        return $directories;
    }

    /**
     * The archive's absolute path, or null when it cannot be determined safely.
     *
     * Prefers the recorded storage_path. Falls back to the conventional name for
     * rows written before that column was populated, so existing backups stay
     * downloadable.
     *
     * A recorded path may be relative to the storage directory (which is what the
     * create path writes, so a moved deployment still finds its archives) or
     * absolute.
     */
    public static function resolve(BackupHistory $backup): ?string
    {
        $recorded = trim((string) ($backup->storage_path ?? ''));

        if ($recorded !== '') {
            return self::absolutise($recorded);
        }

        $name = trim((string) $backup->backup_name);

        if ($name === '' || ! self::isSafeName($name)) {
            return null;
        }

        return self::absolutise(self::dir().DIRECTORY_SEPARATOR.$name.'.zip');
    }

    public static function hasArtifact(BackupHistory $backup): bool
    {
        $path = self::resolve($backup);

        return $path !== null && File::exists($path);
    }

    /**
     * Make a recorded path absolute, treating anything relative as relative to the
     * storage directory.
     */
    public static function absolutise(string $path): string
    {
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($path));

        if ($path === '') {
            return '';
        }

        if (preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 || str_starts_with($path, '/')) {
            return $path;
        }

        return storage_path($path);
    }

    /**
     * The path as stored on the row: relative to the storage directory where
     * possible, so moving the deployment does not orphan every archive.
     */
    public static function relative(string $absolute): string
    {
        $storage = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, storage_path());
        $normalised = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $absolute);

        if (str_starts_with($normalised, $storage)) {
            return ltrim(substr($normalised, strlen($storage)), DIRECTORY_SEPARATOR);
        }

        return $normalised;
    }

    /**
     * Display size from a real byte count.
     *
     * The history table stored round(bytes / 1MB) with two decimals, so a genuine
     * 70 KB archive recorded "0.07 MB" and anything under ~5 KB recorded "0.0 MB" -
     * indistinguishable from empty.
     */
    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2).' MB';
        }

        return round(max(1, $bytes) / 1024, 1).' KB';
    }

    /**
     * A backup name becomes a filename, so it must not be able to escape the
     * backup directory or point somewhere else on disk.
     */
    public static function isSafeName(string $name): bool
    {
        return $name !== ''
            && ! str_contains($name, '..')
            && ! str_contains($name, '/')
            && ! str_contains($name, '\\')
            && ! str_contains($name, "\0");
    }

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

    /**
     * How long a backup of this type should be kept.
     *
     * This used to take min() across every active schedule, so a schedule with a
     * 3-day retention silently shortened the life of every backup including the
     * yearly archive. The real answer is per backup type: a 30-day full backup and a
     * 3-day transaction log are different jobs with different retention, and the
     * value belongs to the schedule that owns the type.
     *
     * With no type given it returns the maximum across active schedules, which is the
     * conservative direction: never delete sooner than the schedule that wants the
     * longest kept archive allows.
     */
    public static function retentionDays(?string $backupType = null): int
    {
        try {
            $query = BackupSchedule::where('status', 'Active');

            if ($backupType !== null && trim($backupType) !== '') {
                $scoped = (clone $query)->where('backup_type', $backupType)->max('retention_days');
                if ((int) $scoped > 0) {
                    return (int) $scoped;
                }
            }

            $broadest = (int) ($query->max('retention_days') ?? 0);
            if ($broadest > 0) {
                return $broadest;
            }
        } catch (\Throwable) {
            // Table may not exist yet (fresh install) — fall through to config.
        }

        return max(1, (int) config('backup.retention_days', 30));
    }

    /**
     * The dump inside an archive, decrypted, with the paths and sizes of
     * everything else in it.
     *
     * The archives are AES-256, which is the right default for a file holding
     * every patient record. It is also true that Windows Explorer's built-in ZIP
     * reader cannot read WinZip AES at all: it lists the entry and its size from
     * the central directory, then fails the extraction with an unspecified error,
     * which looks exactly like an empty or corrupt file. 7-Zip opens it, but
     * that is not something to assume of whoever is handed the archive.
     *
     * So this reads the dump out with the configured passphrase for someone who
     * has already proved who they are. The archive on disk stays encrypted and
     * is never modified; only the copy handed to the operator is plaintext, and
     * handing it over is audited at the call site.
     *
     * @return array{sql:string, entries:array<int,array{name:string,size:int}>, archive_bytes:int}
     *
     * @throws \RuntimeException when the archive is missing, unreadable, or the
     *                           passphrase does not open it.
     */
    public static function readDump(BackupHistory $backup): array
    {
        $path = self::resolve($backup);

        if ($path === null || ! File::exists($path)) {
            throw new \RuntimeException('The archive for this backup is no longer on disk.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new \RuntimeException('The archive could not be opened.');
        }

        $password = self::requireKey();
        $zip->setPassword($password);

        $entries = [];
        $sql = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) $zip->getNameIndex($i);

            if ($stat === false || str_ends_with($name, '/')) {
                continue;
            }

            $entries[] = ['name' => $name, 'size' => (int) ($stat['size'] ?? 0)];

            if ($sql === null && str_ends_with(strtolower($name), '.sql')) {
                $contents = $zip->getFromIndex($i);

                if ($contents === false) {
                    $zip->close();

                    throw new \RuntimeException(
                        'The archive is locked. It needs the BACKUP_ENCRYPTION_KEY passphrase to read.'
                    );
                }

                $sql = $contents;
            }
        }

        $zip->close();

        if ($sql === null) {
            throw new \RuntimeException('This archive contains no database dump.');
        }

        return [
            'sql' => $sql,
            'entries' => $entries,
            'archive_bytes' => (int) filesize($path),
        ];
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
