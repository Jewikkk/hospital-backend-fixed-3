<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('user')->constrained('users')->nullOnDelete();
            $table->uuid('request_id')->nullable()->after('device');
            $table->char('hash_chain', 64)->nullable()->after('request_id');
            $table->index(['logged_at', 'module']);
            $table->index(['severity', 'status']);
            $table->index('user_id');
        });

        // Backfill hash_chain for pre-existing rows (oldest first so the
        // chain verifies). Runs in chunks to stay memory-safe.
        $prev = 'GENESIS';
        DB::table('activity_logs')->orderBy('id')->chunk(500, function ($rows) use (&$prev) {
            foreach ($rows as $row) {
                if (! empty($row->hash_chain)) {
                    $prev = $row->hash_chain;

                    continue;
                }
                $prev = hash('sha256', implode('|', [
                    $prev,
                    (string) $row->logged_at,
                    (string) ($row->user ?? ''),
                    (string) $row->action,
                    (string) ($row->details ?? ''),
                ]));
                DB::table('activity_logs')->where('id', $row->id)->update(['hash_chain' => $prev]);
            }
        });

        // Hard-block DELETE at the DB layer (ORM layer blocked in the
        // ActivityLog model). Only audit:purge bypasses this by dropping
        // the trigger within its own transaction — see command.
        //
        // 'mariadb' is a distinct driver name, not an alias for 'mysql', so a
        // strict === 'mysql' test would skip this on MariaDB and leave the
        // audit trail deletable at the database layer with no error.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS `activity_logs_no_delete`');
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER `activity_logs_no_delete`
                BEFORE DELETE ON `activity_logs`
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Deletes on activity_logs are blocked. Use audit:purge.';
                END
                SQL);
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS `activity_logs_no_delete`');
        }
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropIndex(['logged_at', 'module']);
            $table->dropIndex(['severity', 'status']);
            $table->dropIndex(['user_id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['request_id', 'hash_chain']);
        });
    }
};
