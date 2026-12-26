<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_bot_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 16);
            $table->string('platform_user_id', 128);
            $table->string('platform_chat_id', 128)->nullable();
            $table->string('platform_username', 128)->nullable();
            $table->string('status', 16)->default('active'); // 'active' | 'revoked'
            $table->string('revoked_reason', 32)->nullable();
            $table->json('categories')->nullable(); // application default ['all']
            $table->string('min_level', 16)->default('info');
            $table->timestamp('muted_until')->nullable();
            $table->timestamp('verified_at');
            $table->timestamp('last_notified_at')->nullable();
            $table->string('last_delivery_status', 16)->nullable(); // 'sent' | 'failed'
            $table->text('last_delivery_error')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'platform_user_id'], 'uq_bot_subs_platform_user');
            $table->index(['user_id', 'status'], 'idx_bot_subs_user_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_bot_subscriptions');
    }
};
