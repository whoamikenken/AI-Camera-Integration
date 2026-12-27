<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationChannelDelivery extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'notification_channel_id',
        'idempotency_key',
        'event_category',
        'payload',
        'status_code',
        'response_excerpt',
        'duration_ms',
        'status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'notification_channel_id' => 'integer',
            'payload' => 'array',
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(NotificationChannel::class, 'notification_channel_id');
    }
}
