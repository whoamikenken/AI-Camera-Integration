<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('access_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('access_logs', 'visitor_id')) {
                $table->foreignId('visitor_id')
                    ->nullable()
                    ->after('device_id')
                    ->constrained('visitors')
                    ->nullOnDelete();
                $table->index('visitor_id');
            }
            if (!Schema::hasColumn('access_logs', 'visit_id')) {
                $table->foreignId('visit_id')
                    ->nullable()
                    ->after('visitor_id')
                    ->constrained('visits')
                    ->nullOnDelete();
                $table->index('visit_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('access_logs', function (Blueprint $table) {
            if (Schema::hasColumn('access_logs', 'visit_id')) {
                $table->dropForeign(['visit_id']);
                $table->dropIndex(['visit_id']);
                $table->dropColumn('visit_id');
            }
            if (Schema::hasColumn('access_logs', 'visitor_id')) {
                $table->dropForeign(['visitor_id']);
                $table->dropIndex(['visitor_id']);
                $table->dropColumn('visitor_id');
            }
        });
    }
};
