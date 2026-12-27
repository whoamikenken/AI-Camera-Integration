<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_channels', function (Blueprint $table) {
            $table->text('signing_secret')->nullable()->after('config');
            $table->unsignedInteger('consecutive_failures')->default(0)->after('last_error');
        });

        Schema::create('notification_channel_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_channel_id')
                ->constrained('notification_channels')
                ->cascadeOnDelete();
            $table->string('idempotency_key', 64)->index();
            $table->string('event_category', 64)->default('system');
            $table->json('payload');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->text('response_excerpt')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('status', 24)->default('failed');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['notification_channel_id', 'created_at'], 'idx_nc_deliveries_channel_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_channel_deliveries');

        Schema::table('notification_channels', function (Blueprint $table) {
            $table->dropColumn(['signing_secret', 'consecutive_failures']);
        });
    }
};
