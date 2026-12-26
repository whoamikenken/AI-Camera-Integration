<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            if (!Schema::hasColumn('visits', 'expires_at')) {
                $table->timestamp('expires_at')->nullable()->after('expected_departure');
            }
            if (!Schema::hasColumn('visits', 'sync_status')) {
                $table->string('sync_status', 20)->default('pending')->after('status');
                $table->index('sync_status');
            }
            if (!Schema::hasColumn('visits', 'sync_error')) {
                $table->text('sync_error')->nullable()->after('sync_status');
            }
            if (!Schema::hasColumn('visits', 'synced_at')) {
                $table->timestamp('synced_at')->nullable()->after('sync_error');
            }
            if (!Schema::hasColumn('visits', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('synced_at');
            }

            $table->index(['status', 'expires_at'], 'visits_status_expires_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex('visits_status_expires_at_index');

            if (Schema::hasColumn('visits', 'sync_status')) {
                $table->dropIndex(['sync_status']);
            }
            foreach (['revoked_at', 'synced_at', 'sync_error', 'sync_status', 'expires_at'] as $col) {
                if (Schema::hasColumn('visits', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
