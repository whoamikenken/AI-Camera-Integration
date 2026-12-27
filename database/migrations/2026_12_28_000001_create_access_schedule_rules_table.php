<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('access_schedule_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('name', 128);
            $table->json('days_of_week');
            $table->string('start_time', 8);
            $table->string('end_time', 8);
            $table->string('timezone', 64)->default('UTC');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['organization_id', 'is_active']);
        });

        Schema::table('access_group_personnel', function (Blueprint $table) {
            $table->foreign('schedule_rule_id')
                ->references('id')
                ->on('access_schedule_rules')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('access_group_personnel', function (Blueprint $table) {
            $table->dropForeign(['schedule_rule_id']);
        });

        Schema::dropIfExists('access_schedule_rules');
    }
};
