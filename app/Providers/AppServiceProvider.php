<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // @canEdit('billing') ... @endcanEdit — hides create/edit/approve/
        // delete controls for roles with Read-only access to a module,
        // per the Role Permission Matrix. Read-vs-Full only differs
        // within a module you can already access at all (module-level
        // block/allow is handled by EnsureUserCanAccessModule).
        Blade::if('canEdit', function (string $module) {
            return auth()->check() && auth()->user()->canEditModule($module);
        });
    }
}
