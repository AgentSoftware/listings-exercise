<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Match the calendar-date expression used by the scheduler.
        DB::statement(<<<'SQL'
            CREATE INDEX saved_searches_scheduler_index
            ON saved_searches (alerts_available, strftime('%Y-%m-%d', next_alert_at))
            WHERE deleted_at IS NULL
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS saved_searches_scheduler_index');
        }
    }
};
