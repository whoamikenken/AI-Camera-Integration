<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeCompensationProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'payroll_group_id',
        'pay_basis',
        'base_rate',
        'currency',
        'hourly_rate_override',
        'daily_rate_override',
        'tax_status',
        'fixed_tax_rate',
        'statutory_profile',
        'sss_number',
        'philhealth_number',
        'pagibig_number',
        'tin_number',
        'payment_method',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'bank_account_last4',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_rate' => 'float',
            'hourly_rate_override' => 'float',
            'daily_rate_override' => 'float',
            'fixed_tax_rate' => 'float',
            'statutory_profile' => 'array',
            'bank_account_number' => 'encrypted',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payrollGroup(): BelongsTo
    {
        return $this->belongsTo(PayrollGroup::class);
    }
}
