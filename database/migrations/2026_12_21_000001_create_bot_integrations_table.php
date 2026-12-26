<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('platform', 16); // 'telegram' | 'discord' | 'viber'
            $table->boolean('is_active')->default(false);
            $table->text('credentials'); // encrypted JSON via 'encrypted:array'
            $table->string('bot_username', 128)->nullable();
            $table->timestamp('webhook_registered_at')->nullable();
            $table->text('last_webhook_error')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'platform'], 'uq_bot_integrations_org_platform');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX uq_bot_integrations_global_platform ON bot_integrations (platform) WHERE organization_id IS NULL');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_bot_integrations_global_platform');
        }

        Schema::dropIfExists('bot_integrations');
    }
};
