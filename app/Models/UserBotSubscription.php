<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBotSubscription extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';

    public const REVOKED_USER_UNLINKED = 'user_unlinked';
    public const REVOKED_ADMIN_REVOKED = 'admin_revoked';
    public const REVOKED_ROLE_REMOVED = 'role_removed';
    public const REVOKED_USER_INACTIVE = 'user_inactive';
    public const REVOKED_BLOCKED_BOT = 'blocked_bot';

    public const LEVEL_RANK = [
        'info' => 1,
        'success' => 1,
        'warning' => 2,
        'error' => 3,
        'critical' => 4,
    ];

    protected $fillable = [
        'user_id',
        'platform',
        'platform_user_id',
        'platform_chat_id',
        'platform_username',
        'status',
        'revoked_reason',
        'categories',
        'min_level',
        'muted_until',
        'verified_at',
        'last_notified_at',
        'last_delivery_status',
        'last_delivery_error',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'min_level' => 'info',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'categories' => 'array',
            'muted_until' => 'datetime',
            'verified_at' => 'datetime',
            'last_notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isMuted(): bool
    {
        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    public function matchesNotification(string $category, string $level): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        $eventRank = self::LEVEL_RANK[strtolower($level ?: 'info')] ?? 1;
        $minRank = self::LEVEL_RANK[strtolower($this->min_level ?: 'info')] ?? 1;

        if ($eventRank < $minRank) {
            return false;
        }

        $categories = $this->categories ?: ['all'];
        $lowerCategories = array_map(fn ($item) => strtolower((string) $item), $categories);

        if (in_array('all', $lowerCategories, true)) {
            return true;
        }

        return in_array(strtolower($category), $lowerCategories, true);
    }

    public function toSafeArray(): array
    {
        $user = $this->user;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->pluck('slug')->values()->all(),
            ] : null,
            'platform' => $this->platform,
            'platform_user_id' => $this->platform_user_id,
            'platform_chat_id' => $this->platform_chat_id,
            'platform_username' => $this->platform_username,
            'status' => $this->status,
            'revoked_reason' => $this->revoked_reason,
            'categories' => $this->categories ?: ['all'],
            'min_level' => $this->min_level,
            'is_muted' => $this->isMuted(),
            'muted_until' => $this->muted_until?->toISOString(),
            'verified_at' => $this->verified_at?->toISOString(),
            'last_notified_at' => $this->last_notified_at?->toISOString(),
            'last_delivery_status' => $this->last_delivery_status,
            'last_delivery_error' => $this->last_delivery_error,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
