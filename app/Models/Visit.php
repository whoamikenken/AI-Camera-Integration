<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Visit extends Model
{
    use Auditable, HasFactory;

    public const SYNC_PENDING = 'pending';
    public const SYNC_SYNCED = 'synced';
    public const SYNC_PARTIAL = 'partial';
    public const SYNC_FAILED = 'failed';
    public const SYNC_REVOKED = 'revoked';

    protected $fillable = [
        'id',
        'visitor_id',
        'host_employee_id',
        'personnel_id',
        'device_id',
        'purpose',
        'purpose_detail',
        'expected_arrival',
        'expected_departure',
        'expires_at',
        'check_in_time',
        'check_out_time',
        'overstay_alerted_at',
        'badge_number',
        'nda_signed',
        'status',
        'sync_status',
        'sync_error',
        'synced_at',
        'revoked_at',
        'cancellation_reason',
        'cancelled_by',
        'cancelled_at',
    ];

    protected $casts = [
        'expected_arrival' => 'datetime',
        'expected_departure' => 'datetime',
        'expires_at' => 'datetime',
        'check_in_time' => 'datetime',
        'check_out_time' => 'datetime',
        'overstay_alerted_at' => 'datetime',
        'synced_at' => 'datetime',
        'revoked_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'nda_signed' => 'boolean',
    ];

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'host_employee_id');
    }

    public function hostEmployee(): BelongsTo
    {
        return $this->host();
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class, 'visit_id');
    }

    public function latestAccessLog(): HasOne
    {
        return $this->hasOne(AccessLog::class, 'visit_id')->latestOfMany('captured_at');
    }
}
