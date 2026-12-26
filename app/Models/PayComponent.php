<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayComponent extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'code',
        'name',
        'category',
        'calculation_type',
        'default_amount',
        'is_taxable',
        'bimonthly_split_rule',
        'prorate_on_absence',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_amount' => 'float',
            'is_taxable' => 'boolean',
            'prorate_on_absence' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeePayComponent::class);
    }
}
