<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('access_logs', 'organization_id')) {
            Schema::table('access_logs', function (Blueprint $table) {
                $table->foreignId('organization_id')
                    ->nullable()
                    ->after('device_id')
                    ->constrained('organizations')
                    ->nullOnDelete();
                $table->index('organization_id', 'access_logs_organization_id_idx');
                $table->index(['organization_id', 'captured_at'], 'access_logs_org_captured_at_idx');
            });
        }

        if (! Schema::hasColumn('stranger_snaps', 'organization_id')) {
            Schema::table('stranger_snaps', function (Blueprint $table) {
                $table->foreignId('organization_id')
                    ->nullable()
                    ->after('device_id')
                    ->constrained('organizations')
                    ->nullOnDelete();
                $table->index('organization_id', 'stranger_snaps_organization_id_idx');
                $table->index(['organization_id', 'captured_at'], 'stranger_snaps_org_captured_at_idx');
            });
        }

        // Backfill existing telemetry rows from devices.organization_id (compatible with PostgreSQL & SQLite)
        DB::statement('
            UPDATE access_logs
            SET organization_id = (
                SELECT devices.organization_id
                FROM devices
                WHERE devices.device_id = access_logs.device_id
                LIMIT 1
            )
            WHERE organization_id IS NULL
        ');

        DB::statement('
            UPDATE stranger_snaps
            SET organization_id = (
                SELECT devices.organization_id
                FROM devices
                WHERE devices.device_id = stranger_snaps.device_id
                LIMIT 1
            )
            WHERE organization_id IS NULL
        ');
    }

    public function down(): void
    {
        if (Schema::hasColumn('access_logs', 'organization_id')) {
            Schema::table('access_logs', function (Blueprint $table) {
                $table->dropIndex('access_logs_org_captured_at_idx');
                $table->dropIndex('access_logs_organization_id_idx');
                $table->dropConstrainedForeignId('organization_id');
            });
        }

        if (Schema::hasColumn('stranger_snaps', 'organization_id')) {
            Schema::table('stranger_snaps', function (Blueprint $table) {
                $table->dropIndex('stranger_snaps_org_captured_at_idx');
                $table->dropIndex('stranger_snaps_organization_id_idx');
                $table->dropConstrainedForeignId('organization_id');
            });
        }
    }
};
