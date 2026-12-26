<?php

namespace App\Services\Bots;

use Carbon\Carbon;

readonly class AlertPayload
{
    public const LEVEL_EMOJIS = [
        'info' => 'ℹ️',
        'success' => '✅',
        'warning' => '⚠️',
        'error' => '🚨',
        'critical' => '🔥',
    ];

    public const DISCORD_COLORS = [
        'info' => 0x4F46E5,     // Indigo
        'success' => 0x10B981,  // Emerald
        'warning' => 0xD97706,  // Amber
        'error' => 0xE11D48,    // Rose
        'critical' => 0x9F1239, // Deep Crimson
    ];

    public const FORBIDDEN_META_KEYS = [
        'id_card',
        'tel_num',
        'address',
        'phone',
        'password',
        'token',
        'secret',
        'photo_base64',
        'photo_path',
        'face_template',
        'biometric_template',
        'snap_pic_url',
        'scene_pic_url',
        'sanppic',
        'scenepic',
        'pic',
        'scene',
    ];

    public string $level;

    public string $category;

    /** @var array<string, string|int|float> */
    public array $meta;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $title,
        public string $message,
        string $level = 'info',
        string $category = 'system',
        public ?string $hubUrl = null,
        array $meta = [],
        public ?string $timestamp = null,
    ) {
        $normalizedLevel = strtolower(trim($level));
        $this->level = in_array($normalizedLevel, ['info', 'success', 'warning', 'error', 'critical'], true)
            ? $normalizedLevel
            : 'info';

        $normalizedCategory = strtolower(trim($category));
        $this->category = $normalizedCategory !== '' ? $normalizedCategory : 'system';

        $this->meta = self::sanitizeMeta($meta);
    }

    /**
     * Strip sensitive PII, biometric, image, and credential keys and skip non-scalar values.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, string|int|float>
     */
    public static function sanitizeMeta(array $meta): array
    {
        $sanitized = [];

        foreach ($meta as $key => $value) {
            if (! is_string($key) && ! is_int($key)) {
                continue;
            }

            $keyStr = (string) $key;
            $lowerKey = strtolower(trim($keyStr));

            if ($lowerKey === '' || self::isForbiddenMetaKey($lowerKey)) {
                continue;
            }

            if (! is_scalar($value)) {
                continue;
            }

            if (is_bool($value)) {
                $sanitized[$keyStr] = $value ? 'true' : 'false';

                continue;
            }

            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed === '') {
                    continue;
                }
                $sanitized[$keyStr] = mb_substr($trimmed, 0, 256);

                continue;
            }

            $sanitized[$keyStr] = $value;
        }

        return $sanitized;
    }

    private static function isForbiddenMetaKey(string $lowerKey): bool
    {
        if (in_array($lowerKey, self::FORBIDDEN_META_KEYS, true)) {
            return true;
        }

        foreach (['password', 'secret', 'token', 'base64', 'biometric', 'face_template'] as $needle) {
            if (str_contains($lowerKey, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function emoji(): string
    {
        return self::LEVEL_EMOJIS[$this->level] ?? '🔔';
    }

    public function discordColor(): int
    {
        return self::DISCORD_COLORS[$this->level] ?? self::DISCORD_COLORS['info'];
    }

    public function formattedText(string $timezone = 'Asia/Manila'): string
    {
        try {
            $tz = $timezone !== '' ? $timezone : 'Asia/Manila';
            $dt = $this->timestamp
                ? Carbon::parse($this->timestamp)->timezone($tz)
                : now($tz);
        } catch (\Throwable) {
            $tz = 'Asia/Manila';
            $dt = now($tz);
        }

        $lines = [
            "{$this->emoji()} {$this->title}",
            '[' . strtoupper($this->category) . ' · ' . strtoupper($this->level) . '] — ' . $dt->format('Y-m-d H:i') . " ({$tz})",
            $this->message,
        ];

        $metaCount = 0;
        foreach ($this->meta as $key => $value) {
            if ($metaCount >= 6) {
                break;
            }
            $label = ucwords(str_replace('_', ' ', $key));
            $lines[] = "• {$label}: {$value}";
            $metaCount++;
        }

        $safeHubUrl = $this->safeHubUrl();
        if ($safeHubUrl !== null) {
            $lines[] = '🔗 Open in Hub: ' . $safeHubUrl;
        }

        return implode("\n", $lines);
    }

    public function safeHubUrl(): ?string
    {
        $url = trim((string) ($this->hubUrl ?? ''));
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }
}
