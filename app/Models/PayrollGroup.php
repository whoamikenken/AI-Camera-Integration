<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'payroll_policy_id',
        'name',
        'code',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'payroll_policy_id' => 'integer',
            'is_active' => 'boolean',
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
}
