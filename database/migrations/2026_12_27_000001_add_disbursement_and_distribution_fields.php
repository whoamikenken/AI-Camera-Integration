<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_compensation_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('employee_compensation_profiles', 'bank_name')) {
                $table->string('bank_name', 128)->nullable()->after('payment_method');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'bank_account_number')) {
                $table->text('bank_account_number')->nullable()->after('bank_name');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'bank_account_name')) {
                $table->string('bank_account_name', 128)->nullable()->after('bank_account_number');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'sss_number')) {
                $table->string('sss_number', 32)->nullable()->after('statutory_profile');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'philhealth_number')) {
                $table->string('philhealth_number', 32)->nullable()->after('sss_number');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'pagibig_number')) {
                $table->string('pagibig_number', 32)->nullable()->after('philhealth_number');
            }
            if (! Schema::hasColumn('employee_compensation_profiles', 'tin_number')) {
                $table->string('tin_number', 32)->nullable()->after('pagibig_number');
            }
        });

        Schema::table('payslips', function (Blueprint $table) {
            if (! Schema::hasColumn('payslips', 'distributed_at')) {
                $table->timestamp('distributed_at')->nullable()->after('viewed_at');
            }
            if (! Schema::hasColumn('payslips', 'distribution_channel')) {
                $table->string('distribution_channel', 64)->nullable()->after('distributed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $cols = array_filter([
                'distributed_at',
                'distribution_channel',
            ], fn (string $c) => Schema::hasColumn('payslips', $c));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('employee_compensation_profiles', function (Blueprint $table) {
            $cols = array_filter([
                'bank_account_number',
                'bank_account_name',
                'sss_number',
                'philhealth_number',
                'pagibig_number',
                'tin_number',
            ], fn (string $c) => Schema::hasColumn('employee_compensation_profiles', $c));

            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
