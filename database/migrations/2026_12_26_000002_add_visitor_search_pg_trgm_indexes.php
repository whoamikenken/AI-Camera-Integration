<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations (Perf Task 8.5: PostgreSQL trigram GIN indexes for visitor & visit search).
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visitors_first_name_trgm ON visitors USING gin (first_name gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visitors_last_name_trgm ON visitors USING gin (last_name gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visitors_company_trgm ON visitors USING gin (company gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visitors_phone_trgm ON visitors USING gin (phone gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visitors_email_trgm ON visitors USING gin (email gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visits_badge_number_trgm ON visits USING gin (badge_number gin_trgm_ops)');
            DB::statement('CREATE INDEX IF NOT EXISTS idx_visits_purpose_trgm ON visits USING gin (purpose gin_trgm_ops)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS idx_visits_purpose_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visits_badge_number_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visitors_email_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visitors_phone_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visitors_company_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visitors_last_name_trgm');
            DB::statement('DROP INDEX IF EXISTS idx_visitors_first_name_trgm');
        }
    }
};
