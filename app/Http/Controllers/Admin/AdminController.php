<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\ActivityLog;
use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use ZipArchive;

class AdminController extends Controller
{
    /**
     * Roles a System Administrator is allowed to assign through this UI.
     * 'Unassigned' is deliberately excluded — that state only exists as
     * the automatic landing spot for self-registration, not something an
     * admin should hand-pick when creating an account directly.
     */
    protected function assignableRoles(): array
    {
        return array_diff(array_keys(User::PERMISSIONS), ['Unassigned']);
    }

    public function usersRoles()
    {
        $users = User::orderBy('emp_id')->get();
        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'Active')->count(),
            'admins' => User::where('role', 'System Administrator')->orWhere('role', 'Hospital Administrator')->count(),
            'clinical_staff' => User::whereIn('role', ['Physician', 'Nurse'])->count(),
            'locked' => User::where('status', 'Locked')->count(),
            'pending_inv' => User::where('status', 'Pending')->count(),
        ];
        $roles = $this->assignableRoles();

        return view('pages.admin.users-roles', compact('users', 'stats', 'roles'));
    }

    /**
     * Real account creation. Admin-created accounts are pre-approved
     * (status Active, email pre-verified) since a System Administrator
     * is vouching for them directly — unlike public self-registration,
     * which lands as Unassigned/Pending and needs this same screen to
     * approve it.
     */
    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'emp_id' => ['required', 'string', 'max:50', 'unique:users,emp_id'],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in($this->assignableRoles())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
            'password' => $validated['password'],
            'mfa' => 'Disabled',
            'email_verified_at' => now(),
        ]);

        // role/status aren't mass-assignable (privilege-escalation guard —
        // see User model) so set them explicitly, same pattern as the seeder.
        $user->forceFill([
            'role' => $validated['role'],
            'status' => 'Active',
        ])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Created user account for {$user->name} ({$user->role})",
            'status' => 'Success',
            'severity' => 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account created for {$user->name}.");
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'emp_id' => ['required', 'string', 'max:50', Rule::unique('users', 'emp_id')->ignore($user->id)],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in($this->assignableRoles())],
        ]);

        // Guard: don't let the last System Administrator demote themself
        // (or be demoted) and lock everyone out of Administration.
        if ($user->role === 'System Administrator'
            && $validated['role'] !== 'System Administrator'
            && User::where('role', 'System Administrator')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
        ]);
        $user->forceFill(['role' => $validated['role']])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Updated user account for {$user->name} (role: {$user->role})",
            'status' => 'Success',
            'severity' => 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account updated for {$user->name}.");
    }

    public function toggleLock(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 403, 'You cannot lock your own account.');

        $newStatus = $user->status === 'Locked' ? 'Active' : 'Locked';

        if ($newStatus === 'Locked' && $user->role === 'System Administrator'
            && User::where('role', 'System Administrator')->where('status', 'Active')->count() <= 1) {
            return back()->withErrors(['status' => 'At least one active System Administrator must remain.']);
        }

        $user->forceFill(['status' => $newStatus])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => ($newStatus === 'Locked' ? 'Locked' : 'Unlocked')." user account {$user->name}",
            'status' => 'Success',
            'severity' => $newStatus === 'Locked' ? 'Warning' : 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "{$user->name} is now {$newStatus}.");
    }

    public function destroyUser(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 403, 'You cannot delete your own account.');

        if ($user->role === 'System Administrator' && User::where('role', 'System Administrator')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $name = $user->name;
        $user->delete();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Deleted user account {$name}",
            'status' => 'Success',
            'severity' => 'Warning',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account for {$name} deleted.");
    }

    public function activityLogs()
    {
        $logs = ActivityLog::orderByDesc('logged_at')->get();
        $stats = [
            'total_activities' => $logs->count(),
            'successful' => $logs->where('status', 'Success')->count(),
            'warning' => $logs->where('severity', 'Warning')->count(),
            'critical' => $logs->where('severity', 'Critical')->count(),
            'unique_users' => $logs->unique('user')->count(),
            'failed_attempts' => $logs->where('status', 'Failed')->count(),
        ];

        return view('pages.admin.activity-logs', compact('logs', 'stats'));
    }

    public function systemSettings()
    {
        return view('pages.admin.system-settings');
    }

    public function backupRestore()
    {
        $schedules = BackupSchedule::get();
        $history = BackupHistory::orderByDesc('run_at')->get();
        $used = round(collect(\File::allFiles(storage_path('app')))->sum(fn ($f) => $f->getSize()) / 1048576, 2);

        return view('pages.admin.backup-restore', compact('schedules', 'history', 'used'));
    }

    /**
     * Create a new backup: dump the database with mysqldump and zip the
     * storage/app/public directory. The resulting file is stored under
     * storage/backups/ and a record is written to backup_history.
     */
    public function runBackup(Request $request)
    {
        if (!auth()->check() || !auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to create backups.');
        }

        $timestamp = now()->format('Y-m-d_His');
        $backupName = "hims_backup_{$timestamp}";
        $backupDir = storage_path('backups');
        \File::ensureDirectoryExists($backupDir);

        $sqlFile = $backupDir . "/{$backupName}.sql";
        $zipFile = $backupDir . "/{$backupName}.zip";

        try {
            // 1. Dump the database
            $dbConfig = config('database.connections.mysql');
            $host = $dbConfig['host'];
            $port = $dbConfig['port'] ?? 3306;
            $database = $dbConfig['database'];
            $username = $dbConfig['username'];
            $password = $dbConfig['password'];

            $passwordArg = $password !== '' ? "--password={$password}" : '';
            $cmd = "mysqldump --host={$host} --port={$port} --user={$username} {$passwordArg} --single-transaction --routines --triggers {$database} > \"{$sqlFile}\" 2>&1";
            $result = Process::run($cmd);

            if (!$result->successful()) {
                throw new \RuntimeException("mysqldump failed: " . $result->errorOutput());
            }

            // 2. Zip the database dump + storage/app/public
            $zip = new ZipArchive();
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException("Could not create zip archive.");
            }

            $zip->addFile($sqlFile, "{$backupName}/database.sql");

            $publicPath = storage_path('app/public');
            if (\File::isDirectory($publicPath)) {
                $files = \File::allFiles($publicPath);
                foreach ($files as $file) {
                    $relative = ltrim(str_replace($publicPath, '', $file->getPathname()), '\\/');
                    $zip->addFile($file->getPathname(), "{$backupName}/storage/{$relative}");
                }
            }

            $zip->close();

            // 3. Remove the raw SQL file (zip contains it)
            \File::delete($sqlFile);

            // 4. Record in backup_history
            $fileSize = round(\File::size($zipFile) / 1048576, 2) . ' MB';
            $backup = BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => 'Full Backup',
                'run_at' => now(),
                'size' => $fileSize,
                'status' => 'Success',
                'created_by' => $request->user()->name,
            ]);

            ActivityLog::create([
                'user' => $request->user()->name,
                'action' => "Created backup: {$backupName} ({$fileSize})",
                'module' => 'Administration',
                'details' => json_encode(['backup_id' => $backup->id, 'file' => basename($zipFile), 'size' => $fileSize]),
                'ip_address' => $request->ip(),
                'device' => $request->userAgent(),
                'status' => 'Success',
                'severity' => 'Info',
                'logged_at' => now(),
            ]);

            return back()->with('success', "Backup created successfully: {$backupName} ({$fileSize}).");

        } catch (\Throwable $e) {
            BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => 'Full Backup',
                'run_at' => now(),
                'size' => null,
                'status' => 'Failed',
                'created_by' => $request->user()->name,
            ]);

            ActivityLog::create([
                'user' => $request->user()->name,
                'action' => "Backup failed: {$backupName}",
                'module' => 'Administration',
                'details' => json_encode(['error' => $e->getMessage()]),
                'ip_address' => $request->ip(),
                'device' => $request->userAgent(),
                'status' => 'Failed',
                'severity' => 'Critical',
                'logged_at' => now(),
            ]);

            return back()->with('error', "Backup failed: {$e->getMessage()}");
        }
    }

    /**
     * Restore the system from a backup. The zip must contain a .sql file
     * and optionally a storage/ directory.
     */
    public function restoreBackup(Request $request, BackupHistory $backup)
    {
        if (!auth()->check() || !auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to restore backups.');
        }

        $zipPath = storage_path("backups/{$backup->backup_name}.zip");
        if (!\File::exists($zipPath)) {
            return back()->with('error', "Backup file not found on disk: {$backup->backup_name}.zip");
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException("Could not open backup zip.");
            }

            $tmpDir = storage_path("app/tmp_restore_{$backup->id}");
            \File::ensureDirectoryExists($tmpDir);
            $zip->extractTo($tmpDir);
            $zip->close();

            // Find and import the SQL dump
            $sqlFiles = \File::glob($tmpDir . '/*/*.sql');
            if (empty($sqlFiles)) {
                throw new \RuntimeException("No .sql file found in backup.");
            }

            $sqlFile = $sqlFiles[0];
            $dbConfig = config('database.connections.mysql');
            $host = $dbConfig['host'];
            $port = $dbConfig['port'] ?? 3306;
            $database = $dbConfig['database'];
            $username = $dbConfig['username'];
            $password = $dbConfig['password'];

            $passwordArg = $password !== '' ? "--password={$password}" : '';
            $cmd = "mysql --host={$host} --port={$port} --user={$username} {$passwordArg} {$database} < \"{$sqlFile}\" 2>&1";
            $result = Process::run($cmd);

            if (!$result->successful()) {
                throw new \RuntimeException("MySQL restore failed: " . $result->errorOutput());
            }

            // Restore storage files (skip the backups directory itself)
            $storageDirs = \File::glob($tmpDir . '/*/storage/*');
            $publicPath = storage_path('app/public');
            foreach ($storageDirs as $item) {
                if (\File::isDirectory($item)) {
                    $dirName = basename($item);
                    if ($dirName === 'backups') {
                        continue;
                    }
                    \File::copyDirectory($item, $publicPath . '/' . $dirName);
                } elseif (\File::isFile($item)) {
                    \File::copy($item, $publicPath . '/' . basename($item));
                }
            }

            // Cleanup temp directory
            \File::deleteDirectory($tmpDir);

            ActivityLog::create([
                'user' => $request->user()->name,
                'action' => "Restored system from backup: {$backup->backup_name}",
                'module' => 'Administration',
                'details' => json_encode(['backup_id' => $backup->id]),
                'ip_address' => $request->ip(),
                'device' => $request->userAgent(),
                'status' => 'Success',
                'severity' => 'Warning',
                'logged_at' => now(),
            ]);

            return back()->with('success', "System restored from backup: {$backup->backup_name}.");

        } catch (\Throwable $e) {
            \File::deleteDirectory(storage_path("app/tmp_restore_{$backup->id}"));

            ActivityLog::create([
                'user' => $request->user()->name,
                'action' => "Restore failed from backup: {$backup->backup_name}",
                'module' => 'Administration',
                'details' => json_encode(['error' => $e->getMessage()]),
                'ip_address' => $request->ip(),
                'device' => $request->userAgent(),
                'status' => 'Failed',
                'severity' => 'Critical',
                'logged_at' => now(),
            ]);

            return back()->with('error', "Restore failed: {$e->getMessage()}");
        }
    }

    /**
     * Download a backup file.
     */
    public function downloadBackup(BackupHistory $backup)
    {
        $zipPath = storage_path("backups/{$backup->backup_name}.zip");
        if (!\File::exists($zipPath)) {
            return back()->with('error', "Backup file not found on disk.");
        }

        return response()->download($zipPath, "{$backup->backup_name}.zip");
    }
}