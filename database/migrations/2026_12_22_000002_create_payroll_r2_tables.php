<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Overtime Pre-Approval / Post-Filing Requests
        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->integer('requested_minutes');
            $table->integer('approved_minutes')->nullable();
            $table->text('reason');
            $table->string('status', 24)->default('pending'); // pending, approved, rejected, cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'work_date', 'status'], 'idx_overtime_requests_emp_date_status');
        });

        // 2. Effective-Dated Employee Compensation Profiles
        Schema::create('employee_compensation_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('payroll_group_id')->nullable()->constrained('payroll_groups')->nullOnDelete();
            $table->string('pay_basis', 16)->default('monthly'); // monthly, daily, hourly
            $table->decimal('base_rate', 12, 2);
            $table->char('currency', 3)->default('PHP');
            $table->decimal('hourly_rate_override', 12, 4)->nullable();
            $table->decimal('daily_rate_override', 12, 4)->nullable();
            $table->string('tax_status', 24)->default('standard'); // standard, exempt, fixed_rate
            $table->decimal('fixed_tax_rate', 6, 4)->nullable();
            $table->json('statutory_profile')->nullable();
            $table->string('payment_method', 24)->default('bank_transfer'); // bank_transfer, cash, check
            $table->string('bank_name', 128)->nullable();
            $table->string('bank_account_last4', 8)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['employee_id', 'is_active', 'effective_from', 'effective_to'], 'idx_comp_profiles_emp_effective');
        });

        // 3. Pay Components Catalog (Allowances, Bonuses, Loans, Custom Deductions)
        Schema::create('pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name', 128);
            $table->string('category', 32); // earning_allowance, earning_bonus, deduction_statutory, deduction_loan, deduction_other
            $table->string('calculation_type', 32)->default('fixed'); // fixed, percentage_of_basic, per_worked_day, per_worked_hour
            $table->decimal('default_amount', 12, 2)->default(0.00);
            $table->boolean('is_taxable')->default(true);
            $table->string('bimonthly_split_rule', 24)->default('split_50_50'); // split_50_50, cutoff_1_only, cutoff_2_only, full_each_cutoff
            $table->boolean('prorate_on_absence')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code'], 'uq_pay_components_org_code');
        });

        // 4. Employee-Specific Pay Component Assignments & Loan Balances
        Schema::create('employee_pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('pay_component_id')->constrained('pay_components')->cascadeOnDelete();
            $table->decimal('amount_or_rate', 12, 4);
            $table->decimal('remaining_balance', 12, 2)->nullable();
            $table->integer('priority')->default(100);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['employee_id', 'is_active', 'effective_from', 'effective_to'], 'idx_emp_pay_comp_active');
        });

        // 5. Statutory Contribution Tables (Effective-Dated SSS, PhilHealth, Pag-IBIG, Custom)
        Schema::create('statutory_contribution_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('scheme_code', 32);
            $table->string('name', 128);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('basis_type', 32)->default('basic_salary'); // basic_salary, gross_pay, capped_monthly_credit
            $table->decimal('min_salary', 12, 2)->default(0.00);
            $table->decimal('max_salary', 12, 2)->nullable();
            $table->decimal('salary_credit', 12, 2)->nullable();
            $table->decimal('employee_rate', 7, 6)->default(0.000000);
            $table->decimal('employee_fixed', 12, 2)->default(0.00);
            $table->decimal('employer_rate', 7, 6)->default(0.000000);
            $table->decimal('employer_fixed', 12, 2)->default(0.00);
            $table->decimal('floor_amount', 12, 2)->nullable();
            $table->decimal('cap_amount', 12, 2)->nullable();
            $table->string('bimonthly_split_rule', 24)->default('split_50_50');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['scheme_code', 'is_active', 'effective_from', 'effective_to'], 'idx_stat_contrib_lookup');
        });

        // 6. Progressive Withholding Tax Brackets
        Schema::create('tax_brackets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('tax_regime', 64);
            $table->string('period_frequency', 24); // monthly, bi-monthly
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->integer('bracket_order');
            $table->decimal('min_taxable_income', 12, 2);
            $table->decimal('max_taxable_income', 12, 2)->nullable();
            $table->decimal('base_tax', 12, 2)->default(0.00);
            $table->decimal('excess_rate', 7, 6)->default(0.000000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tax_regime', 'period_frequency', 'is_active', 'effective_from', 'bracket_order'], 'idx_tax_brackets_lookup');
        });

        // 7. Payroll Runs (Period Execution Header & State Machine)
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('payroll_policy_id')->constrained('payroll_policies')->restrictOnDelete();
            $table->foreignId('payroll_group_id')->nullable()->constrained('payroll_groups')->nullOnDelete();
            $table->string('run_code', 64)->unique();
            $table->string('cycle_type', 24); // monthly, bi-monthly, transition
            $table->smallInteger('period_year');
            $table->smallInteger('period_month');
            $table->smallInteger('cutoff_sequence'); // 0, 1, 2, 9
            $table->date('period_start');
            $table->date('period_end');
            $table->date('pay_date')->nullable();
            $table->string('status', 24)->default('DRAFT');
            $table->integer('total_employees')->default(0);
            $table->decimal('total_gross_pay', 14, 2)->default(0.00);
            $table->decimal('total_deductions', 14, 2)->default(0.00);
            $table->decimal('total_net_pay', 14, 2)->default(0.00);
            $table->integer('blocking_anomalies_count')->default(0);
            $table->json('policy_snapshot')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'period_start', 'period_end'], 'idx_payroll_runs_status_period');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                CREATE UNIQUE INDEX uq_payroll_runs_active_period
                ON payroll_runs (organization_id, COALESCE(payroll_group_id, 0), period_start, period_end)
                WHERE status NOT IN ('VOIDED', 'FAILED')
            ");
        }

        // Link attendance_records.locked_by_payroll_run_id -> payroll_runs.id
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreign('locked_by_payroll_run_id', 'fk_attendance_records_locked_run')
                ->references('id')
                ->on('payroll_runs')
                ->nullOnDelete();
            $table->index('locked_by_payroll_run_id', 'idx_attendance_records_locked_run');
        });

        // 8. Payroll Items (Per-Employee Computed Run Summary)
        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('compensation_profile_id')->nullable()->constrained('employee_compensation_profiles')->nullOnDelete();
            $table->string('pay_basis', 16);
            $table->decimal('base_rate', 12, 2);
            $table->decimal('daily_rate', 12, 4);
            $table->decimal('hourly_rate', 12, 4);
            $table->decimal('scheduled_days', 5, 2)->default(0.00);
            $table->decimal('present_days', 5, 2)->default(0.00);
            $table->decimal('half_days', 5, 2)->default(0.00);
            $table->decimal('paid_leave_days', 5, 2)->default(0.00);
            $table->decimal('unpaid_leave_days', 5, 2)->default(0.00);
            $table->decimal('absent_days', 5, 2)->default(0.00);
            $table->decimal('rest_days', 5, 2)->default(0.00);
            $table->decimal('holiday_days', 5, 2)->default(0.00);
            $table->decimal('payable_days', 5, 2)->default(0.00);
            $table->integer('regular_worked_minutes')->default(0);
            $table->integer('late_minutes')->default(0);
            $table->integer('undertime_minutes')->default(0);
            $table->integer('overtime_minutes')->default(0);
            $table->integer('night_diff_minutes')->default(0);
            $table->decimal('basic_pay', 12, 2)->default(0.00);
            $table->decimal('overtime_pay', 12, 2)->default(0.00);
            $table->decimal('holiday_rest_pay', 12, 2)->default(0.00);
            $table->decimal('night_diff_pay', 12, 2)->default(0.00);
            $table->decimal('allowances_total', 12, 2)->default(0.00);
            $table->decimal('adjustments_net', 12, 2)->default(0.00);
            $table->decimal('gross_pay', 12, 2)->default(0.00);
            $table->decimal('late_deduction', 12, 2)->default(0.00);
            $table->decimal('undertime_deduction', 12, 2)->default(0.00);
            $table->decimal('absence_deduction', 12, 2)->default(0.00);
            $table->decimal('statutory_deductions', 12, 2)->default(0.00);
            $table->decimal('tax_deduction', 12, 2)->default(0.00);
            $table->decimal('other_deductions', 12, 2)->default(0.00);
            $table->decimal('total_deductions', 12, 2)->default(0.00);
            $table->decimal('net_pay', 12, 2)->default(0.00);
            $table->decimal('arrears_carried_over', 12, 2)->default(0.00);
            $table->json('attendance_snapshot')->nullable();
            $table->json('anomaly_flags')->nullable();
            $table->string('status', 16)->default('PENDING'); // PENDING, COMPUTED, ERROR, LOCKED
            $table->timestamps();

            $table->unique(['payroll_run_id', 'employee_id'], 'uq_payroll_items_run_emp');
        });

        // 9. Payroll Item Lines (Granular Audit Lines per Payroll Item)
        Schema::create('payroll_item_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_item_id')->constrained('payroll_items')->cascadeOnDelete();
            $table->foreignId('pay_component_id')->nullable()->constrained('pay_components')->nullOnDelete();
            $table->foreignId('employee_pay_component_id')->nullable()->constrained('employee_pay_components')->nullOnDelete();
            $table->string('line_type', 16); // EARNING, DEDUCTION
            $table->string('code', 64);
            $table->string('description', 255);
            $table->decimal('quantity', 10, 4)->default(1.0000);
            $table->decimal('rate', 12, 4)->default(0.0000);
            $table->decimal('multiplier', 6, 4)->default(1.0000);
            $table->decimal('amount', 12, 2)->default(0.00);
            $table->boolean('is_taxable')->default(true);
            $table->integer('sort_order')->default(100);
            $table->timestamps();

            $table->index(['payroll_item_id', 'sort_order'], 'idx_payroll_item_lines_item');
            $table->index('employee_pay_component_id', 'idx_payroll_item_lines_emp_comp');
        });

        // 10. Payroll Adjustments (Post-Finalization Retroactive Earnings/Deductions)
        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('source_payroll_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->foreignId('target_payroll_run_id')->nullable()->constrained('payroll_runs')->nullOnDelete();
            $table->string('adjustment_type', 16); // earning, deduction
            $table->string('code', 64);
            $table->string('description', 255);
            $table->decimal('amount', 12, 2);
            $table->boolean('is_taxable')->default(true);
            $table->date('reference_date')->nullable();
            $table->string('status', 16)->default('pending'); // pending, applied, voided
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'idx_payroll_adjustments_emp_status');
        });

        // 11. Immutable Issued Payslips
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->restrictOnDelete();
            $table->foreignId('payroll_item_id')->unique()->constrained('payroll_items')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('payslip_number', 64)->unique();
            $table->date('period_start');
            $table->date('period_end');
            $table->date('pay_date')->nullable();
            $table->json('snapshot_payload');
            $table->string('pdf_storage_path', 255)->nullable();
            $table->timestamp('published_at')->useCurrent();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'period_end'], 'idx_payslips_emp_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_item_lines');
        Schema::dropIfExists('payroll_items');

        if (Schema::hasTable('attendance_records')) {
            Schema::table('attendance_records', function (Blueprint $table) {
                if (Schema::hasColumn('attendance_records', 'locked_by_payroll_run_id')) {
                    try {
                        $table->dropForeign('fk_attendance_records_locked_run');
                    } catch (\Throwable) {
                    }
                    try {
                        $table->dropIndex('idx_attendance_records_locked_run');
                    } catch (\Throwable) {
                    }
                }
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS uq_payroll_runs_active_period');
        }

        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('tax_brackets');
        Schema::dropIfExists('statutory_contribution_tables');
        Schema::dropIfExists('employee_pay_components');
        Schema::dropIfExists('pay_components');
        Schema::dropIfExists('employee_compensation_profiles');
        Schema::dropIfExists('overtime_requests');
    }
};
