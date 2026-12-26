<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItemLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'payroll_item_id',
        'pay_component_id',
        'employee_pay_component_id',
        'line_type',
        'code',
        'description',
        'quantity',
        'rate',
        'multiplier',
        'amount',
        'is_taxable',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'float',
            'rate' => 'float',
            'multiplier' => 'float',
            'amount' => 'float',
            'is_taxable' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function payrollItem(): BelongsTo
    {
        return $this->belongsTo(PayrollItem::class);
    }

    public function payComponent(): BelongsTo
    {
        return $this->belongsTo(PayComponent::class);
    }

    public function employeePayComponent(): BelongsTo
    {
        return $this->belongsTo(EmployeePayComponent::class);
    }
}
