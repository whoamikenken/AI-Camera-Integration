<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationChannel extends Model
{
    use HasFactory;

    public const DRIVER_DISCORD = 'discord';
    public const DRIVER_TELEGRAM = 'telegram';
    public const DRIVER_SLACK = 'slack';
    public const DRIVER_TEAMS = 'teams';
    public const DRIVER_WEBHOOK = 'webhook';

    public const SUPPORTED_DRIVERS = [
        self::DRIVER_DISCORD,
        self::DRIVER_TELEGRAM,
        self::DRIVER_SLACK,
        self::DRIVER_TEAMS,
        self::DRIVER_WEBHOOK,
    ];

    public const LEVEL_RANK = [
        'info' => 1,
        'warning' => 2,
        'error' => 3,
        'critical' => 4,
    ];

    protected $fillable = [
        'organization_id',
        'name',
        'driver',
        'is_active',
        'config',
        'categories',
        'min_level',
        'last_sent_at',
        'last_status',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'is_active' => 'boolean',
            'config' => 'encrypted:array',
            'categories' => 'array',
            'last_sent_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Check whether this channel should receive a notification of the given category & level.
     */
    public function matchesNotification(string $category, string $level): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $minRank = self::LEVEL_RANK[strtolower($this->min_level ?: 'info')] ?? 1;
        $eventRank = self::LEVEL_RANK[strtolower($level ?: 'info')] ?? 1;
        if ($eventRank < $minRank) {
            return false;
        }

        $categories = $this->categories;
        if (empty($categories) || in_array('all', $categories, true)) {
            return true;
        }

        $cat = strtolower($category);
        $configured = array_map('strtolower', $categories);

        if (in_array($cat, $configured, true)) {
            return true;
        }

        // Legacy category mappings for backwards compatibility
        if (in_array('security', $configured, true) && in_array($cat, ['security', 'alert', 'access', 'stranger'], true)) {
            return true;
        }

        if (in_array('attendance', $configured, true) && in_array($cat, ['attendance', 'regularization'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Safe API representation with sensitive tokens/URLs masked.
     */
    public function toSafeArray(): array
    {
        $cfg = is_array($this->config) ? $this->config : [];
        $maskedConfig = [];

        if (isset($cfg['webhook_url'])) {
            $maskedConfig['webhook_url_masked'] = self::maskSecret((string) $cfg['webhook_url']);
            $maskedConfig['has_webhook_url'] = ! empty($cfg['webhook_url']);
        }
        if (isset($cfg['bot_token'])) {
            $maskedConfig['bot_token_masked'] = self::maskSecret((string) $cfg['bot_token']);
            $maskedConfig['has_bot_token'] = ! empty($cfg['bot_token']);
        }
        if (isset($cfg['chat_id'])) {
            $maskedConfig['chat_id'] = (string) $cfg['chat_id'];
        }
        if (isset($cfg['thread_id'])) {
            $maskedConfig['thread_id'] = (string) $cfg['thread_id'];
        }
        if (isset($cfg['username'])) {
            $maskedConfig['username'] = (string) $cfg['username'];
        }

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'driver' => $this->driver,
            'is_active' => $this->is_active,
            'config' => $maskedConfig,
            'categories' => $this->categories ?: ['all'],
            'min_level' => $this->min_level,
            'last_sent_at' => $this->last_sent_at?->toISOString(),
            'last_status' => $this->last_status,
            'last_error' => $this->last_error,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private static function maskSecret(string $secret): string
    {
        $len = strlen($secret);
        if ($len <= 10) {
            return str_repeat('•', max(4, $len));
        }

        return substr($secret, 0, 12) . '••••••' . substr($secret, -4);
    }
}
