<?php

namespace App\Models;

use App\Services\AccessScheduleEvaluator;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessScheduleRule extends Model
{
    use Auditable, HasFactory;

    protected static function booted(): void
    {
        static::saved(static fn () => AccessScheduleEvaluator::invalidateCache());
        static::deleted(static fn () => AccessScheduleEvaluator::invalidateCache());
    }

    protected $fillable = [
        'organization_id',
        'name',
        'days_of_week',
        'start_time',
        'end_time',
        'timezone',
        'is_active',
    ];

    protected $casts = [
        'organization_id' => 'integer',
        'days_of_week' => 'array',
        'is_active' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForOrganization(Builder $query, ?int $organizationId): Builder
    {
        if ($organizationId === null) {
            return $query;
        }

        return $query->where('organization_id', $organizationId);
    }

    /**
     * Return unique sorted ISO-8601 day numbers (1 = Monday ... 7 = Sunday).
     * Accepts 0 as an alias for Sunday (7).
     *
     * @return array<int, int>
     */
    public function normalizedDaysOfWeek(): array
    {
        $raw = is_array($this->days_of_week) ? $this->days_of_week : [];
        $normalized = [];

        foreach ($raw as $day) {
            if (! is_numeric($day)) {
                continue;
            }
            $intDay = (int) $day;
            if ($intDay === 0) {
                $intDay = 7;
            }
            if ($intDay >= 1 && $intDay <= 7) {
                $normalized[$intDay] = $intDay;
            }
        }

        ksort($normalized);

        return array_values($normalized);
    }
}
