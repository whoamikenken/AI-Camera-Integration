<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPolicy extends Model
{
    use HasFactory;

    public const CYCLE_MONTHLY = 'monthly';
    public const CYCLE_BIMONTHLY = 'bi-monthly';

    public const DEFAULT_OT_MULTIPLIERS = [
        'regular' => ['work' => 1.00, 'ot' => 1.25, 'nd' => 0.10],
        'rest_day' => ['work' => 1.30, 'ot' => 1.69, 'nd' => 0.10],
        'special_non_working' => ['work' => 1.30, 'ot' => 1.69, 'nd' => 0.10],
        'rest_day_special_non_working' => ['work' => 1.50, 'ot' => 1.95, 'nd' => 0.10],
        'regular_holiday' => ['work' => 2.00, 'ot' => 2.60, 'nd' => 0.10],
        'rest_day_regular_holiday' => ['work' => 2.60, 'ot' => 3.38, 'nd' => 0.10],
        'special_working' => ['work' => 1.00, 'ot' => 1.25, 'nd' => 0.10],
        'company_holiday' => ['work' => 1.00, 'ot' => 1.25, 'nd' => 0.10],
    ];

    protected $fillable = [
        'organization_id',
        'name',
        'cycle_type',
        'cutoff_1_end_day',
        'cutoff_2_end_day',
        'pay_day_1',
        'pay_day_2',
        'working_days_per_year',
        'rate_divisor_mode',
        'high_absence_fallback_threshold',
        'standard_hours_per_day',
        'night_diff_start',
        'night_diff_end',
        'night_diff_rate',
        'min_net_pay_floor',
        'tax_regime',
        'incomplete_punch_policy',
        'overtime_approval_mode',
        'rest_day_is_paid_if_unworked',
        'special_non_working_paid_unworked',
        'ot_multipliers',
        'effective_from',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'cutoff_1_end_day' => 'integer',
            'cutoff_2_end_day' => 'integer',
            'pay_day_1' => 'integer',
            'pay_day_2' => 'integer',
            'working_days_per_year' => 'integer',
            'high_absence_fallback_threshold' => 'float',
            'standard_hours_per_day' => 'float',
            'night_diff_rate' => 'float',
            'min_net_pay_floor' => 'float',
            'rest_day_is_paid_if_unworked' => 'boolean',
            'special_non_working_paid_unworked' => 'boolean',
            'ot_multipliers' => 'array',
            'effective_from' => 'date:Y-m-d',
            'is_default' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(PayrollGroup::class);
    }
}
