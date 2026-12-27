<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MusterCheckin extends Model
{
    use Auditable, HasFactory;

    public const SUBJECT_EMPLOYEE = 'employee';
    public const SUBJECT_VISITOR = 'visitor';

    public const STATUS_UNACCOUNTED = 'unaccounted';
    public const STATUS_ACCOUNTED = 'accounted';
    public const STATUS_MISSING = 'missing';
    public const STATUS_EXEMPT = 'exempt';

    public const SUBJECT_TYPES = [
        self::SUBJECT_EMPLOYEE,
        self::SUBJECT_VISITOR,
    ];

    public const STATUSES = [
        self::STATUS_UNACCOUNTED,
        self::STATUS_ACCOUNTED,
        self::STATUS_MISSING,
        self::STATUS_EXEMPT,
    ];

    protected $fillable = [
        'emergency_event_id',
        'subject_type',
        'subject_id',
        'status',
        'accounted_by',
        'accounted_at',
        'notes',
    ];

    protected $casts = [
        'emergency_event_id' => 'integer',
        'subject_id' => 'integer',
        'accounted_by' => 'integer',
        'accounted_at' => 'datetime',
    ];

    public function emergencyEvent(): BelongsTo
    {
        return $this->belongsTo(EmergencyEvent::class);
    }

    public function accountedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accounted_by');
    }
}
