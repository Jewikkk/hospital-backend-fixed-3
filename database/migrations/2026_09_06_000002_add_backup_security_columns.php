<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_history', function (Blueprint $table) {
            $table->string('storage_path')->nullable()->after('backup_name');
            $table->char('checksum_sha256', 64)->nullable()->after('size');
            $table->string('encryption_algorithm')->nullable()->after('checksum_sha256');
            $table->timestamp('encrypted_at')->nullable()->after('encryption_algorithm');
            $table->timestamp('expires_at')->nullable()->after('encrypted_at');
            $table->timestamp('restored_at')->nullable()->after('expires_at');
            $table->index(['status', 'run_at']);
        });
    }

    public function down(): void
    {
        Schema::table('backup_history', function (Blueprint $table) {
            $table->dropIndex(['status', 'run_at']);
            $table->dropColumn([
                'storage_path',
                'checksum_sha256',
                'encryption_algorithm',
                'encrypted_at',
                'expires_at',
                'restored_at',
            ]);
        });
    }
};
