<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 128);
            $table->string('cycle_type', 24)->default('bi-monthly'); // 'monthly' | 'bi-monthly'
            $table->unsignedSmallInteger('cutoff_1_end_day')->nullable(); // 1..27
            $table->unsignedSmallInteger('cutoff_2_end_day')->nullable(); // D1+1..31
            $table->unsignedSmallInteger('pay_day_1')->nullable(); // 1..31
            $table->unsignedSmallInteger('pay_day_2')->nullable(); // 1..31
            $table->unsignedSmallInteger('working_days_per_year')->default(261);
            $table->string('rate_divisor_mode', 32)->default('working_days_per_year');
            $table->decimal('high_absence_fallback_threshold', 4, 2)->default(0.50);
            $table->decimal('standard_hours_per_day', 4, 2)->default(8.00);
            $table->time('night_diff_start')->default('22:00:00');
            $table->time('night_diff_end')->default('06:00:00');
            $table->decimal('night_diff_rate', 5, 4)->default(0.1000);
            $table->decimal('min_net_pay_floor', 12, 2)->default(0.00);
            $table->string('tax_regime', 64)->default('PH_TRAIN_2023');
            $table->string('incomplete_punch_policy', 24)->default('block_run');
            $table->string('overtime_approval_mode', 24)->default('pre_approved_only');
            $table->boolean('rest_day_is_paid_if_unworked')->default(false);
            $table->boolean('special_non_working_paid_unworked')->default(false);
            $table->json('ot_multipliers')->nullable();
            $table->date('effective_from')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['organization_id', 'is_default'], 'idx_payroll_policies_org_default');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('
                CREATE UNIQUE INDEX uq_payroll_policies_org_default
                ON payroll_policies (organization_id)
                WHERE is_default = TRUE
            ');
        }

        Schema::create('payroll_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('payroll_policy_id')->constrained('payroll_policies')->restrictOnDelete();
            $table->string('name', 128);
            $table->string('code', 64);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code'], 'uq_payroll_groups_org_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_groups');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_payroll_policies_org_default');
        }

        Schema::dropIfExists('payroll_policies');
    }
};
