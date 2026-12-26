<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            if (!Schema::hasColumn('visitors', 'photo_base64')) {
                $table->longText('photo_base64')->nullable()->after('photo_path');
            }
            if (!Schema::hasColumn('visitors', 'camera_person_sn')) {
                $table->string('camera_person_sn', 64)->nullable()->after('photo_base64');
                $table->index('camera_person_sn');
            }
            if (!Schema::hasColumn('visitors', 'source_stranger_snap_id')) {
                $table->foreignId('source_stranger_snap_id')
                    ->nullable()
                    ->after('camera_person_sn')
                    ->constrained('stranger_snaps')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('visitors', 'notes')) {
                $table->text('notes')->nullable()->after('block_reason');
            }

            if (!Schema::hasIndex('visitors', 'visitors_phone_index')) {
                $table->index('phone', 'visitors_phone_index');
            }
            if (!Schema::hasIndex('visitors', 'visitors_name_index')) {
                $table->index(['first_name', 'last_name'], 'visitors_name_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('visitors', function (Blueprint $table) {
            if (Schema::hasIndex('visitors', 'visitors_name_index')) {
                $table->dropIndex('visitors_name_index');
            }

            if (Schema::hasColumn('visitors', 'source_stranger_snap_id')) {
                $table->dropForeign(['source_stranger_snap_id']);
                $table->dropColumn('source_stranger_snap_id');
            }
            if (Schema::hasColumn('visitors', 'camera_person_sn')) {
                $table->dropIndex(['camera_person_sn']);
                $table->dropColumn('camera_person_sn');
            }
            if (Schema::hasColumn('visitors', 'photo_base64')) {
                $table->dropColumn('photo_base64');
            }
            if (Schema::hasColumn('visitors', 'notes')) {
                $table->dropColumn('notes');
            }
        });
    }
};
