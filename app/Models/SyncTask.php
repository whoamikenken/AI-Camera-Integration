<?php

namespace App\Models;

use App\Services\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncTask extends Model
{
    use HasFactory, MassPrunable;

    protected $fillable = [
        'device_id',
        'personnel_id',
        'action',
        'status',
        'attempts',
        'error_message',
        'payload',
    ];

    protected $casts = [
        'personnel_id' => 'integer',
        'attempts' => 'integer',
        'payload' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'personnel_id');
    }

    /**
     * Get the prunable model query using configured retention policy.
     */
    public function prunable(): Builder
    {
        $days = (int) SettingService::get('retention.sync_tasks_days', 30);
        if ($days <= 0) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('created_at', '<=', now()->subDays($days));
    }
}
