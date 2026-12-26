<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BotIntegration extends Model
{
    use HasFactory;

    public const PLATFORM_TELEGRAM = 'telegram';
    public const PLATFORM_DISCORD = 'discord';
    public const PLATFORM_VIBER = 'viber';

    public const PLATFORMS = [
        self::PLATFORM_TELEGRAM,
        self::PLATFORM_DISCORD,
        self::PLATFORM_VIBER,
    ];

    protected $fillable = [
        'organization_id',
        'platform',
        'is_active',
        'credentials',
        'bot_username',
        'webhook_registered_at',
        'last_webhook_error',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected $attributes = [
        'is_active' => false,
    ];

    protected function casts(): array
    {
        return [
            'organization_id' => 'integer',
            'is_active' => 'boolean',
            'credentials' => 'encrypted:array',
            'webhook_registered_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForPlatform(Builder $query, string $platform): Builder
    {
        return $query->where('platform', strtolower(trim($platform)));
    }

    public static function resolveForOrganization(?int $organizationId, string $platform): ?self
    {
        $normalized = strtolower(trim($platform));

        if ($organizationId !== null) {
            $orgMatch = static::query()
                ->active()
                ->forPlatform($normalized)
                ->where('organization_id', $organizationId)
                ->first();

            if ($orgMatch !== null) {
                return $orgMatch;
            }
        }

        return static::query()
            ->active()
            ->forPlatform($normalized)
            ->whereNull('organization_id')
            ->first();
    }

    public function hasRequiredCredentials(): bool
    {
        $creds = is_array($this->credentials) ? $this->credentials : [];

        return match ($this->platform) {
            self::PLATFORM_TELEGRAM => self::nonEmpty($creds['bot_token'] ?? null)
                && self::nonEmpty($creds['webhook_secret'] ?? null),
            self::PLATFORM_DISCORD => self::nonEmpty($creds['application_id'] ?? null)
                && self::nonEmpty($creds['public_key'] ?? null)
                && self::nonEmpty($creds['bot_token'] ?? null),
            self::PLATFORM_VIBER => (bool) config('bots.viber.enabled', true)
                && self::nonEmpty($creds['auth_token'] ?? null),
            default => false,
        };
    }

    public function toSafeArray(): array
    {
        $creds = is_array($this->credentials) ? $this->credentials : [];

        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'platform' => $this->platform,
            'is_active' => (bool) $this->is_active,
            'bot_username' => $this->bot_username,
            'has_credentials' => $this->hasRequiredCredentials(),
            'credentials' => self::maskCredentialsForPlatform($this->platform, $creds),
            'webhook_url' => self::webhookUrlForPlatform($this->platform),
            'webhook_registered_at' => $this->webhook_registered_at?->toISOString(),
            'last_webhook_error' => $this->last_webhook_error,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    public static function safePlaceholder(string $platform, ?int $organizationId = null): array
    {
        $normalized = strtolower(trim($platform));

        return [
            'id' => null,
            'organization_id' => $organizationId,
            'platform' => $normalized,
            'is_active' => false,
            'bot_username' => null,
            'has_credentials' => false,
            'credentials' => self::maskCredentialsForPlatform($normalized, []),
            'webhook_url' => self::webhookUrlForPlatform($normalized),
            'webhook_registered_at' => null,
            'last_webhook_error' => null,
            'created_at' => null,
            'updated_at' => null,
        ];
    }

    public static function webhookUrlForPlatform(string $platform): string
    {
        return rtrim((string) config('bots.public_base_url', 'http://localhost:8000'), '/')
            . '/api/webhooks/bots/'
            . strtolower(trim($platform));
    }

    /**
     * @param  array<string, mixed>  $creds
     * @return array<string, mixed>
     */
    private static function maskCredentialsForPlatform(string $platform, array $creds): array
    {
        return match ($platform) {
            self::PLATFORM_TELEGRAM => [
                'bot_token_masked' => self::maskSecret((string) ($creds['bot_token'] ?? '')),
                'has_bot_token' => self::nonEmpty($creds['bot_token'] ?? null),
                'webhook_secret_masked' => self::maskSecret((string) ($creds['webhook_secret'] ?? '')),
                'has_webhook_secret' => self::nonEmpty($creds['webhook_secret'] ?? null),
            ],
            self::PLATFORM_DISCORD => [
                'application_id' => trim((string) ($creds['application_id'] ?? '')),
                'has_application_id' => self::nonEmpty($creds['application_id'] ?? null),
                'public_key_masked' => self::maskSecret((string) ($creds['public_key'] ?? '')),
                'has_public_key' => self::nonEmpty($creds['public_key'] ?? null),
                'bot_token_masked' => self::maskSecret((string) ($creds['bot_token'] ?? '')),
                'has_bot_token' => self::nonEmpty($creds['bot_token'] ?? null),
            ],
            self::PLATFORM_VIBER => [
                'auth_token_masked' => self::maskSecret((string) ($creds['auth_token'] ?? '')),
                'has_auth_token' => self::nonEmpty($creds['auth_token'] ?? null),
            ],
            default => [],
        };
    }

    private static function maskSecret(string $secret): string
    {
        $trimmed = trim($secret);
        $len = strlen($trimmed);

        if ($len === 0) {
            return '';
        }

        if ($len <= 8) {
            return str_repeat('•', max(4, $len));
        }

        return substr($trimmed, 0, 4) . '••••••' . substr($trimmed, -4);
    }

    private static function nonEmpty(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
