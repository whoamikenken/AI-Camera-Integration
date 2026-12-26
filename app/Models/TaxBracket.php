<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxBracket extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'tax_regime',
        'period_frequency',
        'effective_from',
        'effective_to',
        'bracket_order',
        'min_taxable_income',
        'max_taxable_income',
        'base_tax',
        'excess_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'bracket_order' => 'integer',
            'min_taxable_income' => 'float',
            'max_taxable_income' => 'float',
            'base_tax' => 'float',
            'excess_rate' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
