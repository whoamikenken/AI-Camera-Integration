<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollAdjustment extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'employee_id',
        'source_payroll_run_id',
        'target_payroll_run_id',
        'adjustment_type',
        'code',
        'description',
        'amount',
        'is_taxable',
        'reference_date',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'is_taxable' => 'boolean',
            'reference_date' => 'date:Y-m-d',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function sourceRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'source_payroll_run_id');
    }

    public function targetRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'target_payroll_run_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
