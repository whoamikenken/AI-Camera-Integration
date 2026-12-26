<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            if (! Schema::hasColumn('shifts', 'pairing_mode')) {
                $table->string('pairing_mode', 24)->default('first_in_last_out');
            }
            if (! Schema::hasColumn('shifts', 'paid_break')) {
                $table->boolean('paid_break')->default(false);
            }
            if (! Schema::hasColumn('shifts', 'break_deduction_after_hours')) {
                $table->decimal('break_deduction_after_hours', 4, 2)->default(5.00);
            }
            if (! Schema::hasColumn('shifts', 'pre_shift_window_minutes')) {
                $table->integer('pre_shift_window_minutes')->default(240);
            }
            if (! Schema::hasColumn('shifts', 'post_shift_cutoff_minutes')) {
                $table->integer('post_shift_cutoff_minutes')->default(360);
            }
            if (! Schema::hasColumn('shifts', 'overtime_threshold_minutes')) {
                $table->integer('overtime_threshold_minutes')->default(30);
            }
            if (! Schema::hasColumn('shifts', 'overtime_eligible')) {
                $table->boolean('overtime_eligible')->default(true);
            }
            if (! Schema::hasColumn('shifts', 'night_diff_eligible')) {
                $table->boolean('night_diff_eligible')->default(true);
            }
            if (! Schema::hasColumn('shifts', 'late_calculation_mode')) {
                $table->string('late_calculation_mode', 24)->default('from_shift_start');
            }
        });

        Schema::table('holidays', function (Blueprint $table) {
            if (! Schema::hasColumn('holidays', 'payroll_type')) {
                $table->string('payroll_type', 32)->default('regular_holiday');
            }
            if (! Schema::hasColumn('holidays', 'is_paid_if_unworked')) {
                $table->boolean('is_paid_if_unworked')->default(true);
            }
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('leave_requests', 'day_portion')) {
                $table->string('day_portion', 16)->default('full_day');
            }
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_attendance_punches_access_log_id ON attendance_punches (access_log_id) WHERE access_log_id IS NOT NULL');
        }

        Schema::table('attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_records', 'work_day_type')) {
                $table->string('work_day_type', 32)->default('regular');
            }
            if (! Schema::hasColumn('attendance_records', 'worked_minutes')) {
                $table->integer('worked_minutes')->default(0);
            }
            if (! Schema::hasColumn('attendance_records', 'undertime_minutes')) {
                $table->integer('undertime_minutes')->default(0);
            }
            if (! Schema::hasColumn('attendance_records', 'overtime_minutes')) {
                $table->integer('overtime_minutes')->default(0);
            }
            if (! Schema::hasColumn('attendance_records', 'approved_overtime_minutes')) {
                $table->integer('approved_overtime_minutes')->default(0);
            }
            if (! Schema::hasColumn('attendance_records', 'night_diff_minutes')) {
                $table->integer('night_diff_minutes')->default(0);
            }
            if (! Schema::hasColumn('attendance_records', 'is_anomaly')) {
                $table->boolean('is_anomaly')->default(false);
            }
            if (! Schema::hasColumn('attendance_records', 'anomaly_type')) {
                $table->string('anomaly_type', 32)->nullable();
            }
            if (! Schema::hasColumn('attendance_records', 'locked_by_payroll_run_id')) {
                $table->unsignedBigInteger('locked_by_payroll_run_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $cols = array_filter([
                'work_day_type',
                'worked_minutes',
                'undertime_minutes',
                'overtime_minutes',
                'approved_overtime_minutes',
                'night_diff_minutes',
                'is_anomaly',
                'anomaly_type',
                'locked_by_payroll_run_id',
            ], fn ($c) => Schema::hasColumn('attendance_records', $c));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        $driver = DB::getDriverName();
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS uq_attendance_punches_access_log_id');
        }

        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'day_portion')) {
                $table->dropColumn('day_portion');
            }
        });

        Schema::table('holidays', function (Blueprint $table) {
            $cols = array_filter(['payroll_type', 'is_paid_if_unworked'], fn ($c) => Schema::hasColumn('holidays', $c));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('shifts', function (Blueprint $table) {
            $cols = array_filter([
                'pairing_mode',
                'paid_break',
                'break_deduction_after_hours',
                'pre_shift_window_minutes',
                'post_shift_cutoff_minutes',
                'overtime_threshold_minutes',
                'overtime_eligible',
                'night_diff_eligible',
                'late_calculation_mode',
            ], fn ($c) => Schema::hasColumn('shifts', $c));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
