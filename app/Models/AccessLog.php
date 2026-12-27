<?php

namespace App\Models;

use App\Services\ImageStorageService;
use App\Services\SettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Events\ModelsPruned;
use Illuminate\Support\Facades\URL;

class AccessLog extends Model
{
    use HasFactory, MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'device_id',
        'organization_id',
        'visitor_id',
        'visit_id',
        'person_id',
        'customize_id',
        'person_uuid',
        'person_name',
        'verify_status',
        'verify_type',
        'person_type',
        'similarity',
        'snap_pic_url',
        'scene_pic_url',
        'target_pos',
        'is_no_mask',
        'captured_at',
        'created_at',
    ];

    protected $casts = [
        'organization_id' => 'integer',
        'visitor_id' => 'integer',
        'visit_id' => 'integer',
        'person_id' => 'integer',
        'customize_id' => 'integer',
        'verify_status' => 'integer',
        'verify_type' => 'integer',
        'person_type' => 'integer',
        'similarity' => 'decimal:2',
        'target_pos' => 'array',
        'is_no_mask' => 'integer',
        'captured_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'customize_id', 'customize_id');
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /**
     * Get the prunable model query using configured retention policy.
     */
    public function prunable(): Builder
    {
        $days = (int) SettingService::get('retention.access_logs_days', 365);
        if ($days <= 0) {
            return static::query()->whereRaw('1 = 0');
        }

        $cutoff = now()->subDays($days);

        return static::query()->where(function (Builder $query) use ($cutoff) {
            $query->where('captured_at', '<=', $cutoff)
                ->orWhere(function (Builder $fallback) use ($cutoff) {
                    $fallback->whereNull('captured_at')
                        ->where('created_at', '<=', $cutoff);
                });
        });
    }

    /**
     * Batch-delete associated verification snapshot media files before mass-pruning rows.
     */
    public function pruneAll(int $chunkSize = 1000): int
    {
        $storage = app(ImageStorageService::class);
        $total = 0;

        do {
            $rows = $this->prunable()
                ->select(['id', 'snap_pic_url', 'scene_pic_url'])
                ->limit($chunkSize)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            $mediaPaths = [];
            $ids = [];

            foreach ($rows as $row) {
                $ids[] = $row->id;
                if ($snap = $row->getRawOriginal('snap_pic_url')) {
                    $mediaPaths[] = $snap;
                }
                if ($scene = $row->getRawOriginal('scene_pic_url')) {
                    $mediaPaths[] = $scene;
                }
            }

            if (! empty($mediaPaths)) {
                $storage->deleteStoredMediaBatch($mediaPaths);
            }

            $count = static::whereKey($ids)->delete();
            $total += $count;

            if ($count > 0) {
                event(new ModelsPruned(static::class, $total));
            }
        } while ($count > 0);

        return $total;
    }

    public function getSnapPicUrlAttribute($value): ?string
    {
        if (empty($value) || str_starts_with($value, 'data:') || str_starts_with($value, 'blob:') || str_contains($value, 'signature=')) {
            return $value;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) && !str_contains($value, '/api/media/') && !str_contains($value, '/storage/')) {
            return $value;
        }
        $path = ltrim(preg_replace('#^.*?/api/media/#', '', preg_replace('#^.*?/storage/#', '', $value)), '/');
        $path = explode('?', $path)[0];
        try {
            return URL::temporarySignedRoute('media.show', now()->addHours(2), ['path' => $path]);
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public function getScenePicUrlAttribute($value): ?string
    {
        if (empty($value) || str_starts_with($value, 'data:') || str_starts_with($value, 'blob:') || str_contains($value, 'signature=')) {
            return $value;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) && !str_contains($value, '/api/media/') && !str_contains($value, '/storage/')) {
            return $value;
        }
        $path = ltrim(preg_replace('#^.*?/api/media/#', '', preg_replace('#^.*?/storage/#', '', $value)), '/');
        $path = explode('?', $path)[0];
        try {
            return URL::temporarySignedRoute('media.show', now()->addHours(2), ['path' => $path]);
        } catch (\Throwable $e) {
            return $value;
        }
    }
}
