<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 128);
            $table->string('driver', 32); // discord, telegram, slack, teams, webhook
            $table->boolean('is_active')->default(true);
            $table->text('config'); // encrypted JSON payload (webhook_url, bot_token, chat_id, etc.)
            $table->json('categories')->nullable(); // null or ['all'] => all categories
            $table->string('min_level', 16)->default('info'); // info, warning, error, critical
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_status', 24)->nullable(); // sent, failed
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'driver'], 'idx_notification_channels_active_driver');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_channels');
    }
};
