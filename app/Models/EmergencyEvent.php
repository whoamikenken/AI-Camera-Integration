<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmergencyEvent extends Model
{
    use Auditable, HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_RESOLVED = 'resolved';

    public const TYPES = [
        'fire',
        'earthquake',
        'lockdown',
        'evacuation',
        'medical',
        'drill',
        'other',
    ];

    protected $fillable = [
        'organization_id',
        'location_id',
        'triggered_by',
        'resolved_by',
        'type',
        'status',
        'notes',
        'triggered_at',
        'resolved_at',
    ];

    protected $casts = [
        'organization_id' => 'integer',
        'location_id' => 'integer',
        'triggered_by' => 'integer',
        'resolved_by' => 'integer',
        'triggered_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(MusterCheckin::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}
