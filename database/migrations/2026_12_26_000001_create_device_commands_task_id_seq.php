<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations (Perf Task 8.6: Atomic PostgreSQL sequence for device_commands.task_id).
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE SEQUENCE IF NOT EXISTS device_commands_task_id_seq START WITH 1');
            DB::statement("SELECT setval('device_commands_task_id_seq', GREATEST(COALESCE((SELECT MAX(task_id) FROM device_commands), 0) + 1, 1), false)");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP SEQUENCE IF EXISTS device_commands_task_id_seq');
        }
    }
};
