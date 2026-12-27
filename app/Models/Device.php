<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Device extends Model
{
    use Auditable, HasFactory;

    public const ROLE_ENTRY = 'entry';

    public const ROLE_EXIT = 'exit';

    public const ROLE_BIDIRECTIONAL = 'bidirectional';

    public const ROLE_VISITOR_KIOSK = 'visitor_kiosk';

    public const META_CACHE_TTL = 600;

    public const ROLES = [
        self::ROLE_ENTRY,
        self::ROLE_EXIT,
        self::ROLE_BIDIRECTIONAL,
        self::ROLE_VISITOR_KIOSK,
    ];

    protected $fillable = [
        'device_id',
        'name',
        'scheme',
        'protocol_mode',
        'ip_address',
        'port',
        'username',
        'password',
        'device_type',
        'mqtt_topic',
        'is_active',
        'last_heartbeat_at',
        'organization_id',
        'location_id',
        'device_role',
        'department_ids',
    ];

    protected $hidden = [
        'password',
    ];

    /**
     * Exclude high-frequency automated heartbeat timestamp updates from the security audit trail.
     *
     * @var list<string>
     */
    protected array $auditExclude = [
        'last_heartbeat_at',
        'last_seen_ip',
    ];

    protected $casts = [
        'port' => 'integer',
        'device_type' => 'integer',
        'is_active' => 'boolean',
        'last_heartbeat_at' => 'datetime',
        'department_ids' => 'array',
    ];

    protected static function booted(): void
    {
        static::saved(function () {
            Cache::forget('csp_active_device_origins');
        });

        static::deleted(function () {
            Cache::forget('csp_active_device_origins');
        });
    }

    public function getPasswordAttribute($value): ?string
    {
        if (empty($value)) {
            return $value;
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            try {
                return decrypt($value);
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                return $value;
            }
        }
    }

    public function setPasswordAttribute($value): void
    {
        if (empty($value)) {
            $this->attributes['password'] = $value;
            return;
        }

        try {
            \Illuminate\Support\Facades\Crypt::decryptString($value);
            $this->attributes['password'] = $value;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            try {
                decrypt($value);
                $this->attributes['password'] = $value;
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                $this->attributes['password'] = \Illuminate\Support\Facades\Crypt::encryptString($value);
            }
        }
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function accessLogs(): HasMany
    {
        return $this->hasMany(AccessLog::class, 'device_id', 'device_id');
    }

    public function strangerSnaps(): HasMany
    {
        return $this->hasMany(StrangerSnap::class, 'device_id', 'device_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(DeviceAlert::class, 'device_id', 'device_id');
    }

    public function syncTasks(): HasMany
    {
        return $this->hasMany(SyncTask::class, 'device_id', 'device_id');
    }

    public function accessGroups(): BelongsToMany
    {
        return $this->belongsToMany(AccessGroup::class, 'access_group_device');
    }

    public function getEndpointUrlAttribute(): string
    {
        $scheme = $this->scheme ?: 'http';
        $host = preg_replace('#^https?://#i', '', rtrim($this->ip_address, '/'));
        $portStr = ($scheme === 'https' && $this->port == 443) || ($scheme === 'http' && $this->port == 80)
            ? ''
            : ":{$this->port}";

        return "{$scheme}://{$host}{$portStr}";
    }

    public function getIsOnlineAttribute(): bool
    {
        if (! $this->last_heartbeat_at) {
            return false;
        }

        return abs($this->last_heartbeat_at->diffInSeconds(now())) <= 90;
    }

    public function isWanReversePoll(): bool
    {
        return $this->protocol_mode === 'wan_http' || $this->scheme === 'wan_http';
    }

    /**
     * Build the cacheable metadata array for high-frequency webhook & reverse-poll auth/routing.
     * Password remains encrypted ciphertext so plaintext credentials are never stored in Redis.
     */
    public function toCachedMeta(): array
    {
        return [
            'id' => $this->id,
            'device_id' => $this->device_id,
            'name' => $this->name,
            'ip_address' => $this->ip_address,
            'port' => $this->port,
            'username' => $this->username,
            'password_encrypted' => $this->attributes['password'] ?? $this->getRawOriginal('password'),
            'is_active' => (bool) $this->is_active,
            'scheme' => $this->scheme,
            'protocol_mode' => $this->protocol_mode,
            'device_role' => $this->device_role,
            'organization_id' => $this->organization_id,
        ];
    }

    /**
     * Resolve cached device auth & routing metadata (invalidated via DeviceObserver).
     */
    public static function getCachedMeta(string $deviceId): ?array
    {
        $deviceId = trim($deviceId);
        if ($deviceId === '') {
            return null;
        }

        $cacheKey = "device_meta:{$deviceId}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        if ($cached === false) {
            return null;
        }

        $device = static::where('device_id', $deviceId)->first();
        if (!$device) {
            Cache::put($cacheKey, false, 60);
            return null;
        }

        $meta = $device->toCachedMeta();
        Cache::put($cacheKey, $meta, self::META_CACHE_TTL);

        return $meta;
    }

    /**
     * Hydrate an in-memory Device instance from cached metadata without querying the database.
     */
    public static function findCachedByDeviceId(string $deviceId): ?self
    {
        $meta = static::getCachedMeta($deviceId);
        if (!$meta) {
            return null;
        }

        $device = new static();
        $device->setRawAttributes([
            'id' => $meta['id'],
            'device_id' => $meta['device_id'],
            'name' => $meta['name'],
            'ip_address' => $meta['ip_address'],
            'port' => $meta['port'] ?? 1883,
            'username' => $meta['username'],
            'password' => $meta['password_encrypted'] ?? null,
            'is_active' => $meta['is_active'],
            'scheme' => $meta['scheme'] ?? null,
            'protocol_mode' => $meta['protocol_mode'] ?? null,
            'device_role' => $meta['device_role'] ?? null,
            'organization_id' => $meta['organization_id'] ?? null,
        ], true);
        $device->exists = true;

        return $device;
    }
}
