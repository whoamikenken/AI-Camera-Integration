<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatutoryContributionTable extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'scheme_code',
        'name',
        'effective_from',
        'effective_to',
        'basis_type',
        'min_salary',
        'max_salary',
        'salary_credit',
        'employee_rate',
        'employee_fixed',
        'employer_rate',
        'employer_fixed',
        'floor_amount',
        'cap_amount',
        'bimonthly_split_rule',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'min_salary' => 'float',
            'max_salary' => 'float',
            'salary_credit' => 'float',
            'employee_rate' => 'float',
            'employee_fixed' => 'float',
            'employer_rate' => 'float',
            'employer_fixed' => 'float',
            'floor_amount' => 'float',
            'cap_amount' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
