<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PayrollItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_run_id',
        'employee_id',
        'compensation_profile_id',
        'pay_basis',
        'base_rate',
        'daily_rate',
        'hourly_rate',
        'scheduled_days',
        'present_days',
        'half_days',
        'paid_leave_days',
        'unpaid_leave_days',
        'absent_days',
        'rest_days',
        'holiday_days',
        'payable_days',
        'regular_worked_minutes',
        'late_minutes',
        'undertime_minutes',
        'overtime_minutes',
        'night_diff_minutes',
        'basic_pay',
        'overtime_pay',
        'holiday_rest_pay',
        'night_diff_pay',
        'allowances_total',
        'adjustments_net',
        'gross_pay',
        'late_deduction',
        'undertime_deduction',
        'absence_deduction',
        'statutory_deductions',
        'tax_deduction',
        'other_deductions',
        'total_deductions',
        'net_pay',
        'arrears_carried_over',
        'attendance_snapshot',
        'anomaly_flags',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'base_rate' => 'float',
            'daily_rate' => 'float',
            'hourly_rate' => 'float',
            'scheduled_days' => 'float',
            'present_days' => 'float',
            'half_days' => 'float',
            'paid_leave_days' => 'float',
            'unpaid_leave_days' => 'float',
            'absent_days' => 'float',
            'rest_days' => 'float',
            'holiday_days' => 'float',
            'payable_days' => 'float',
            'regular_worked_minutes' => 'integer',
            'late_minutes' => 'integer',
            'undertime_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'night_diff_minutes' => 'integer',
            'basic_pay' => 'float',
            'overtime_pay' => 'float',
            'holiday_rest_pay' => 'float',
            'night_diff_pay' => 'float',
            'allowances_total' => 'float',
            'adjustments_net' => 'float',
            'gross_pay' => 'float',
            'late_deduction' => 'float',
            'undertime_deduction' => 'float',
            'absence_deduction' => 'float',
            'statutory_deductions' => 'float',
            'tax_deduction' => 'float',
            'other_deductions' => 'float',
            'total_deductions' => 'float',
            'net_pay' => 'float',
            'arrears_carried_over' => 'float',
            'attendance_snapshot' => 'array',
            'anomaly_flags' => 'array',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function compensationProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeCompensationProfile::class, 'compensation_profile_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollItemLine::class)->orderBy('sort_order');
    }

    public function payslip(): HasOne
    {
        return $this->hasOne(Payslip::class);
    }
}
