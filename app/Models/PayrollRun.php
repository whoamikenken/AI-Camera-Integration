<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_CALCULATING = 'CALCULATING';
    public const STATUS_COMPUTED = 'COMPUTED';
    public const STATUS_REVIEWED = 'REVIEWED';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_FINALIZED = 'FINALIZED';
    public const STATUS_PAID = 'PAID';
    public const STATUS_VOIDED = 'VOIDED';
    public const STATUS_FAILED = 'FAILED';

    protected $fillable = [
        'organization_id',
        'payroll_policy_id',
        'payroll_group_id',
        'run_code',
        'cycle_type',
        'period_year',
        'period_month',
        'cutoff_sequence',
        'period_start',
        'period_end',
        'pay_date',
        'status',
        'total_employees',
        'total_gross_pay',
        'total_deductions',
        'total_net_pay',
        'blocking_anomalies_count',
        'policy_snapshot',
        'computed_at',
        'reviewed_by',
        'reviewed_at',
        'approved_by',
        'approved_at',
        'finalized_by',
        'finalized_at',
        'paid_at',
        'voided_by',
        'voided_at',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'cutoff_sequence' => 'integer',
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'pay_date' => 'date:Y-m-d',
            'total_employees' => 'integer',
            'total_gross_pay' => 'float',
            'total_deductions' => 'float',
            'total_net_pay' => 'float',
            'blocking_anomalies_count' => 'integer',
            'policy_snapshot' => 'array',
            'computed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'finalized_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(PayrollPolicy::class, 'payroll_policy_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PayrollGroup::class, 'payroll_group_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function lockedAttendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'locked_by_payroll_run_id');
    }
}
