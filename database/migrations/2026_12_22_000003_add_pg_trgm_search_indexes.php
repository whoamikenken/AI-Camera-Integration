<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations (Perf Task 7.4: PostgreSQL trigram GIN indexes for ILIKE search).
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_personnel_name_trgm ON personnel USING gin (name gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_access_logs_person_name_trgm ON access_logs USING gin (person_name gin_trgm_ops)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_access_logs_person_name_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_personnel_name_trgm');
        }
    }
};
