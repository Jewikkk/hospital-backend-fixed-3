<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AdminController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Tests\TestCase;

/**
 * Fresh container images (HostForge) contain storage/framework, storage/logs
 * and storage/application — their placeholder .gitignore files are tracked —
 * but NOT storage/app, the runtime upload root, which is deliberately
 * untracked. The Backup & Restore page used to 500 there:
 * AdminController::backupRestore() summed File::allFiles(storage_path('app'))
 * without a directory guard, and Symfony Finder throws
 * DirectoryNotFoundException for a missing path ("The /app/storage/app
 * directory does not exist"). Every other scan on that page is guarded; this
 * test pins the last one.
 */
class BackupPageMissingStorageDirTest extends TestCase
{
    use RefreshDatabase;

    public function test_backup_restore_page_renders_when_storage_app_is_missing(): void
    {
        // Simulate the fresh image: framework/logs/application exist, app/ does not.
        $simulated = sys_get_temp_dir().'/hims-storage-sim-'.uniqid();
        foreach (['application', 'framework/cache', 'framework/views', 'framework/sessions', 'logs'] as $leaf) {
            mkdir("$simulated/$leaf", 0777, true);
        }

        try {
            app()->useStoragePath($simulated);

            // Pre-fix this threw Symfony\Component\Finder\Exception\DirectoryNotFoundException.
            $view = app(AdminController::class)->backupRestore();
            $this->assertInstanceOf(View::class, $view);

            $html = $view->render();

            // The storage breakdown section rendered, reporting zeros for the
            // absent directories rather than crashing the page.
            $this->assertStringContainsString('Database Backups', $html);
        } finally {
            File::deleteDirectory($simulated);
        }
    }
}
