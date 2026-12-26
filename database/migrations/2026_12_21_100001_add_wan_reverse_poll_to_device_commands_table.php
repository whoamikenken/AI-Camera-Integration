<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('device_commands')) {
            Schema::table('device_commands', function (Blueprint $table) {
                if (! Schema::hasColumn('device_commands', 'transport')) {
                    $table->string('transport', 32)->default('mqtt')->after('operator')->index();
                }
                if (! Schema::hasColumn('device_commands', 'task_id')) {
                    $table->unsignedBigInteger('task_id')->nullable()->after('message_id')->index();
                }
                if (! Schema::hasColumn('device_commands', 'progress_text')) {
                    $table->string('progress_text', 128)->nullable()->after('error_message');
                }
                if (! Schema::hasColumn('device_commands', 'result_payload')) {
                    $table->json('result_payload')->nullable()->after('response');
                }
                $table->index(['device_id', 'transport', 'status'], 'device_commands_device_transport_status_idx');
            });
        }

        if (Schema::hasTable('devices') && ! Schema::hasColumn('devices', 'protocol_mode')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->string('protocol_mode', 32)->default('mqtt')->after('scheme')->index();
            });
        }

        if (Schema::hasTable('sync_tasks') && ! Schema::hasColumn('sync_tasks', 'payload')) {
            Schema::table('sync_tasks', function (Blueprint $table) {
                $table->json('payload')->nullable()->after('error_message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('device_commands')) {
            Schema::table('device_commands', function (Blueprint $table) {
                $table->dropIndex('device_commands_device_transport_status_idx');
                $cols = array_filter(['transport', 'task_id', 'progress_text', 'result_payload'], fn ($c) => Schema::hasColumn('device_commands', $c));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('devices') && Schema::hasColumn('devices', 'protocol_mode')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('protocol_mode');
            });
        }

        if (Schema::hasTable('sync_tasks') && Schema::hasColumn('sync_tasks', 'payload')) {
            Schema::table('sync_tasks', function (Blueprint $table) {
                $table->dropColumn('payload');
            });
        }
    }
};
