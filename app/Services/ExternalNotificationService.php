<?php

namespace App\Services;

use App\Jobs\SendExternalNotificationJob;
use App\Models\NotificationChannel;
use App\Models\NotificationChannelDelivery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ExternalNotificationService
{
    public const ACTIVE_CHANNELS_CACHE_KEY = 'external_notifications:active_channels';

    public const ACTIVE_CHANNELS_CACHE_TTL_SECONDS = 60;

    public const SIGNATURE_HEADER = 'X-CameraHub-Signature-256';

    public const DELIVERY_ID_HEADER = 'X-CameraHub-Delivery-Id';

    private static ?int $registeredDispatcherId = null;

    /**
     * Optional DNS resolver hook for deterministic SSRF testing.
     *
     * @var null|callable(string): array<int, string>
     */
    private static $dnsResolver = null;

    private const DISCORD_COLORS = [
        'info' => 0x4F46E5,     // Indigo
        'warning' => 0xD97706,  // Amber
        'error' => 0xE11D48,    // Rose
        'critical' => 0x9F1239, // Deep Crimson
    ];

    private const LEVEL_EMOJIS = [
        'info' => 'ℹ️',
        'warning' => '⚠️',
        'error' => '🚨',
        'critical' => '🔥',
    ];

    private const FORBIDDEN_HOSTNAMES = [
        'localhost',
        'ip6-localhost',
        'ip6-loopback',
        'metadata.google.internal',
        'metadata.goog',
        'metadata',
    ];

    public static function setDnsResolver(?callable $resolver): void
    {
        self::$dnsResolver = $resolver;
    }

    public static function invalidateActiveChannelsCache(): void
    {
        try {
            Cache::forget(self::ACTIVE_CHANNELS_CACHE_KEY);
        } catch (\Throwable $e) {
            Log::debug("ExternalNotificationService: Skipped cache invalidation: {$e->getMessage()}");
        }
    }

    /**
     * Validate an outbound webhook URL against SSRF vectors.
     * Returns null when safe, or a human-readable error message when rejected.
     */
    public static function validateOutboundUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return 'Webhook URL is required.';
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return 'Webhook URL is malformed.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return 'Webhook URL must use the http or https scheme.';
        }

        $rawHost = (string) ($parts['host'] ?? '');
        if ($rawHost === '') {
            return 'Webhook URL must include a valid host.';
        }

        $host = strtolower(trim($rawHost, '[]'));
        if ($host === '') {
            return 'Webhook URL must include a valid host.';
        }

        // Reject forbidden hostnames and local/internal suffixes
        if (
            in_array($host, self::FORBIDDEN_HOSTNAMES, true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
        ) {
            return 'Webhook URL targets a forbidden local or internal host.';
        }

        // Reject obfuscated numeric/hex/octal IP representations (e.g., 2130706433, 0x7f000001)
        if (ctype_digit($host) || preg_match('/^0x[0-9a-f]+$/i', $host)) {
            return 'Webhook URL must not target a raw numeric or obfuscated IP address.';
        }

        // Literal IPv4 or IPv6 address
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublicIp($host)) {
                return 'Webhook URL must not target private, loopback, link-local, or metadata IP addresses.';
            }

            return null;
        }

        // Domain name: resolve DNS records and ensure every resolved IP is public
        $resolvedIps = self::resolveHostIps($host);
        foreach ($resolvedIps as $ip) {
            if (! self::isPublicIp($ip)) {
                return 'Webhook URL resolves to a private, loopback, link-local, or metadata IP address.';
            }
        }

        return null;
    }

    public static function isSafeOutboundUrl(string $url): bool
    {
        return self::validateOutboundUrl($url) === null;
    }

    /**
     * Check whether an IPv4 or IPv6 address is publicly routable.
     */
    public static function isPublicIp(string $ip): bool
    {
        $ip = trim($ip, '[]');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // Unwrap IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1 or ::ffff:169.254.169.254)
        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16) {
                $prefix = substr($packed, 0, 12);
                if ($prefix === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff") {
                    $mappedIpv4 = inet_ntop(substr($packed, 12, 4));
                    if ($mappedIpv4 !== false) {
                        return self::isPublicIp($mappedIpv4);
                    }
                }
            }
        }

        // Reject private and reserved ranges (10/8, 127/8, 169.254/16, 172.16/12, 192.168/16, 0/8, ::1, fc00::/7, fe80::/10, etc.)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Explicitly reject CGNAT 100.64.0.0/10 (100.64.0.0 - 100.127.255.255)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            $cgnatStart = ip2long('100.64.0.0');
            $cgnatEnd = ip2long('100.127.255.255');
            if ($long >= $cgnatStart && $long <= $cgnatEnd) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private static function resolveHostIps(string $host): array
    {
        if (self::$dnsResolver !== null) {
            $ips = (self::$dnsResolver)($host);

            return is_array($ips) ? array_values(array_filter($ips, 'is_string')) : [];
        }

        $ips = [];

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($ips)) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Compute HMAC-SHA256 signature header value for a raw JSON payload body.
     */
    public static function computeSignature(string $rawBody, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    }

    /**
     * Queue delivery to all active external channels matching the notification's category, level, and tenant scope.
     */
    public static function dispatchForNotification(
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = [],
        ?int $organizationId = null
    ): int {
        self::ensureCacheInvalidationListeners();

        try {
            $channels = self::getActiveChannels();
        } catch (\Throwable $e) {
            Log::debug("ExternalNotificationService: Skipped channel lookup: {$e->getMessage()}");
            return 0;
        }

        if (empty($channels)) {
            return 0;
        }

        $resolvedOrgId = $organizationId;
        if ($resolvedOrgId === null && isset($meta['organization_id']) && is_numeric($meta['organization_id'])) {
            $resolvedOrgId = (int) $meta['organization_id'];
        }

        $payload = [
            'title' => $title,
            'message' => $message,
            'level' => strtolower($level ?: 'info'),
            'category' => strtolower($category ?: 'system'),
            'action_url' => $actionUrl,
            'meta' => $meta,
            'timestamp' => now()->toISOString(),
        ];

        $dispatched = 0;
        foreach ($channels as $entry) {
            // Tenant isolation: when organizationId is provided, only deliver to that org's channels or global (NULL) channels
            if ($resolvedOrgId !== null) {
                $channelOrgId = $entry['organization_id'] ?? null;
                if ($channelOrgId !== null && (int) $channelOrgId !== $resolvedOrgId) {
                    continue;
                }
            }

            $channel = (new NotificationChannel())->forceFill([
                'id' => $entry['id'],
                'organization_id' => $entry['organization_id'] ?? null,
                'is_active' => $entry['is_active'],
                'categories' => $entry['categories'],
                'min_level' => $entry['min_level'],
            ]);

            if (! $channel->matchesNotification($payload['category'], $payload['level'])) {
                continue;
            }

            try {
                SendExternalNotificationJob::dispatch($entry['id'], $payload);
                $dispatched++;
            } catch (\Throwable $e) {
                Log::warning("ExternalNotificationService: Failed to queue channel #{$entry['id']}: {$e->getMessage()}");
            }
        }

        return $dispatched;
    }

    /**
     * @return array<int, array{id: int, organization_id: ?int, is_active: bool, categories: ?array, min_level: ?string}>
     */
    private static function getActiveChannels(): array
    {
        $loader = static function (): array {
            return NotificationChannel::query()
                ->where('is_active', true)
                ->get(['id', 'organization_id', 'is_active', 'categories', 'min_level'])
                ->map(static fn (NotificationChannel $channel): array => [
                    'id' => (int) $channel->id,
                    'organization_id' => $channel->organization_id !== null ? (int) $channel->organization_id : null,
                    'is_active' => (bool) $channel->is_active,
                    'categories' => is_array($channel->categories) ? $channel->categories : null,
                    'min_level' => $channel->min_level,
                ])
                ->all();
        };

        try {
            $cached = Cache::remember(
                self::ACTIVE_CHANNELS_CACHE_KEY,
                self::ACTIVE_CHANNELS_CACHE_TTL_SECONDS,
                $loader
            );

            return is_array($cached) ? $cached : [];
        } catch (\Throwable $e) {
            return $loader();
        }
    }

    private static function ensureCacheInvalidationListeners(): void
    {
        $dispatcher = NotificationChannel::getEventDispatcher();
        if ($dispatcher === null) {
            return;
        }

        $dispatcherId = spl_object_id($dispatcher);
        if (self::$registeredDispatcherId === $dispatcherId) {
            return;
        }
        self::$registeredDispatcherId = $dispatcherId;

        NotificationChannel::saved(static function (NotificationChannel $channel): void {
            if (
                $channel->wasRecentlyCreated
                || $channel->wasChanged(['is_active', 'categories', 'min_level', 'organization_id', 'driver'])
            ) {
                self::invalidateActiveChannelsCache();
            }
        });

        NotificationChannel::deleted(static fn () => self::invalidateActiveChannelsCache());
    }

    /**
     * Deliver a notification payload immediately to a single NotificationChannel,
     * logging the attempt in notification_channel_deliveries and enforcing circuit-breaker auto-pause.
     *
     * @return array{ok: bool, status_code: ?int, error: ?string, delivery_id: ?int, idempotency_key: string, duration_ms: int, circuit_breaker_tripped: bool}
     */
    public function sendToChannel(NotificationChannel $channel, array $payload, ?string $idempotencyKey = null): array
    {
        $cfg = is_array($channel->config) ? $channel->config : [];
        $deliveryId = $idempotencyKey ?: (string) Str::uuid();
        $signingSecret = is_string($channel->signing_secret) && $channel->signing_secret !== ''
            ? $channel->signing_secret
            : null;

        $startedAt = hrtime(true);

        try {
            $result = match ($channel->driver) {
                NotificationChannel::DRIVER_DISCORD => $this->sendDiscord($cfg, $payload, $deliveryId, $signingSecret),
                NotificationChannel::DRIVER_TELEGRAM => $this->sendTelegram($cfg, $payload),
                NotificationChannel::DRIVER_SLACK => $this->sendSlack($cfg, $payload, $deliveryId, $signingSecret),
                NotificationChannel::DRIVER_TEAMS => $this->sendTeams($cfg, $payload, $deliveryId, $signingSecret),
                NotificationChannel::DRIVER_WEBHOOK => $this->sendGenericWebhook($cfg, $payload, $deliveryId, $signingSecret),
                default => [
                    'ok' => false,
                    'status_code' => null,
                    'error' => "Unsupported driver: {$channel->driver}",
                    'response_excerpt' => "Unsupported driver: {$channel->driver}",
                ],
            };
        } catch (\Throwable $e) {
            $result = [
                'ok' => false,
                'status_code' => null,
                'error' => $e->getMessage(),
                'response_excerpt' => $e->getMessage(),
            ];
        }

        $durationMs = (int) max(0, round((hrtime(true) - $startedAt) / 1_000_000));
        $ok = (bool) ($result['ok'] ?? false);
        $excerpt = isset($result['response_excerpt'])
            ? mb_substr((string) $result['response_excerpt'], 0, 1000)
            : ($ok ? null : mb_substr((string) ($result['error'] ?? ''), 0, 1000));

        $delivery = null;
        try {
            $delivery = NotificationChannelDelivery::create([
                'notification_channel_id' => $channel->id,
                'idempotency_key' => $deliveryId,
                'event_category' => strtolower((string) ($payload['category'] ?? 'system')),
                'payload' => $payload,
                'status_code' => $result['status_code'] ?? null,
                'response_excerpt' => $excerpt !== '' ? $excerpt : null,
                'duration_ms' => $durationMs,
                'status' => $ok ? 'sent' : 'failed',
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning("ExternalNotificationService: Failed to record delivery ledger for channel #{$channel->id}: {$e->getMessage()}");
        }

        // Circuit-breaker & status tracking
        $circuitBreakerTripped = false;
        if ($ok) {
            $updates = [
                'last_sent_at' => now(),
                'last_status' => 'sent',
                'last_error' => null,
                'consecutive_failures' => 0,
            ];
        } else {
            $consecutiveFailures = ((int) ($channel->consecutive_failures ?? 0)) + 1;
            $updates = [
                'last_sent_at' => now(),
                'last_status' => 'failed',
                'last_error' => mb_substr((string) ($result['error'] ?? 'Unknown error'), 0, 1000),
                'consecutive_failures' => $consecutiveFailures,
            ];

            if ($consecutiveFailures >= NotificationChannel::CIRCUIT_BREAKER_THRESHOLD) {
                $updates['is_active'] = false;
                $circuitBreakerTripped = true;
                Log::warning("ExternalNotificationService: Circuit breaker tripped for channel #{$channel->id} ({$channel->name}) after {$consecutiveFailures} consecutive failures. Channel auto-paused.");
            }
        }

        $channel->forceFill($updates)->save();

        if ($circuitBreakerTripped) {
            self::invalidateActiveChannelsCache();
        }

        return [
            'ok' => $ok,
            'status_code' => $result['status_code'] ?? null,
            'error' => $result['error'] ?? null,
            'delivery_id' => $delivery?->id,
            'idempotency_key' => $deliveryId,
            'duration_ms' => $durationMs,
            'circuit_breaker_tripped' => $circuitBreakerTripped,
        ];
    }

    /**
     * Post a JSON body to an outbound webhook URL with SSRF protection, delivery ID, and optional HMAC signature.
     *
     * @return array{ok: bool, status_code: ?int, error: ?string, response_excerpt: ?string}
     */
    private function postSignedJson(
        string $url,
        array $body,
        string $deliveryId,
        ?string $signingSecret,
        string $label
    ): array {
        $ssrfError = self::validateOutboundUrl($url);
        if ($ssrfError !== null) {
            return [
                'ok' => false,
                'status_code' => null,
                'error' => "SSRF blocked: {$ssrfError}",
                'response_excerpt' => "SSRF blocked: {$ssrfError}",
            ];
        }

        $rawBody = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($rawBody === false) {
            return [
                'ok' => false,
                'status_code' => null,
                'error' => 'Failed to JSON-encode outbound webhook payload.',
                'response_excerpt' => 'Failed to JSON-encode outbound webhook payload.',
            ];
        }

        $headers = [
            self::DELIVERY_ID_HEADER => $deliveryId,
        ];
        if ($signingSecret !== null && $signingSecret !== '') {
            $headers[self::SIGNATURE_HEADER] = self::computeSignature($rawBody, $signingSecret);
        }

        $response = Http::timeout(10)
            ->acceptJson()
            ->withOptions(['allow_redirects' => false])
            ->withHeaders($headers)
            ->withBody($rawBody, 'application/json')
            ->post($url);

        $excerpt = mb_substr($response->body(), 0, 500);

        return [
            'ok' => $response->successful(),
            'status_code' => $response->status(),
            'error' => $response->successful() ? null : "{$label} HTTP {$response->status()}: " . mb_substr($response->body(), 0, 300),
            'response_excerpt' => $excerpt !== '' ? $excerpt : null,
        ];
    }

    private function sendDiscord(array $cfg, array $payload, string $deliveryId, ?string $signingSecret): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Discord webhook URL is not configured.', 'response_excerpt' => 'Discord webhook URL is not configured.'];
        }

        $level = strtolower((string) ($payload['level'] ?? 'info'));
        $category = strtoupper((string) ($payload['category'] ?? 'system'));
        $emoji = self::LEVEL_EMOJIS[$level] ?? '🔔';
        $color = self::DISCORD_COLORS[$level] ?? self::DISCORD_COLORS['info'];

        $fields = [
            ['name' => 'Category', 'value' => $category, 'inline' => true],
            ['name' => 'Severity', 'value' => strtoupper($level), 'inline' => true],
        ];

        $meta = $payload['meta'] ?? [];
        if (is_array($meta)) {
            $added = 0;
            foreach ($meta as $k => $v) {
                if ($added >= 4 || is_array($v) || is_object($v) || $v === null || $v === '') {
                    continue;
                }
                $fields[] = [
                    'name' => ucwords(str_replace('_', ' ', (string) $k)),
                    'value' => mb_substr((string) $v, 0, 256),
                    'inline' => true,
                ];
                $added++;
            }
        }

        $body = [
            'username' => trim((string) ($cfg['username'] ?? '')) ?: 'AI Camera Hub Alerts',
            'embeds' => [[
                'title' => "{$emoji} " . mb_substr((string) ($payload['title'] ?? 'System Alert'), 0, 240),
                'description' => mb_substr((string) ($payload['message'] ?? ''), 0, 4000),
                'color' => $color,
                'fields' => $fields,
                'footer' => ['text' => 'Intelligent AI Camera Hub'],
                'timestamp' => $payload['timestamp'] ?? now()->toISOString(),
            ]],
        ];

        return $this->postSignedJson($url, $body, $deliveryId, $signingSecret, 'Discord');
    }

    private function sendTelegram(array $cfg, array $payload): array
    {
        $token = trim((string) ($cfg['bot_token'] ?? ''));
        $chatId = trim((string) ($cfg['chat_id'] ?? ''));

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Telegram bot_token and chat_id are required.', 'response_excerpt' => 'Telegram bot_token and chat_id are required.'];
        }

        $level = strtolower((string) ($payload['level'] ?? 'info'));
        $category = strtoupper((string) ($payload['category'] ?? 'system'));
        $emoji = self::LEVEL_EMOJIS[$level] ?? '🔔';

        $esc = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $lines = [
            "{$emoji} <b>" . $esc((string) ($payload['title'] ?? 'System Alert')) . '</b>',
            '<i>[' . $esc($category) . ' · ' . $esc(strtoupper($level)) . ']</i>',
            '',
            $esc((string) ($payload['message'] ?? '')),
        ];

        $meta = $payload['meta'] ?? [];
        if (is_array($meta) && ! empty($meta)) {
            $metaLines = [];
            foreach ($meta as $k => $v) {
                if (count($metaLines) >= 4 || is_array($v) || is_object($v) || $v === null || $v === '') {
                    continue;
                }
                $label = ucwords(str_replace('_', ' ', (string) $k));
                $metaLines[] = '• <b>' . $esc($label) . ':</b> ' . $esc((string) $v);
            }
            if (! empty($metaLines)) {
                $lines[] = '';
                $lines = array_merge($lines, $metaLines);
            }
        }

        $body = [
            'chat_id' => $chatId,
            'text' => mb_substr(implode("\n", $lines), 0, 4096),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if (! empty($cfg['thread_id'])) {
            $body['message_thread_id'] = (int) $cfg['thread_id'];
        }

        $url = "https://api.telegram.org/bot{$token}/sendMessage";
        $response = Http::timeout(10)->acceptJson()->post($url, $body);

        $ok = $response->successful() && ($response->json('ok') !== false);
        $excerpt = mb_substr($response->body(), 0, 500);

        return [
            'ok' => $ok,
            'status_code' => $response->status(),
            'error' => $ok ? null : "Telegram HTTP {$response->status()}: " . mb_substr((string) ($response->json('description') ?? $response->body()), 0, 300),
            'response_excerpt' => $excerpt !== '' ? $excerpt : null,
        ];
    }

    private function sendSlack(array $cfg, array $payload, string $deliveryId, ?string $signingSecret): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Slack webhook URL is not configured.', 'response_excerpt' => 'Slack webhook URL is not configured.'];
        }

        $level = strtolower((string) ($payload['level'] ?? 'info'));
        $category = strtoupper((string) ($payload['category'] ?? 'system'));
        $emoji = self::LEVEL_EMOJIS[$level] ?? '🔔';

        $body = [
            'text' => "{$emoji} *{$payload['title']}* (`{$category}` / `" . strtoupper($level) . "`)\n{$payload['message']}",
        ];

        return $this->postSignedJson($url, $body, $deliveryId, $signingSecret, 'Slack');
    }

    private function sendTeams(array $cfg, array $payload, string $deliveryId, ?string $signingSecret): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Microsoft Teams webhook URL is not configured.', 'response_excerpt' => 'Microsoft Teams webhook URL is not configured.'];
        }

        $level = strtoupper((string) ($payload['level'] ?? 'INFO'));
        $category = strtoupper((string) ($payload['category'] ?? 'SYSTEM'));

        $body = [
            'text' => "**[{$category} · {$level}] {$payload['title']}**\n\n{$payload['message']}",
        ];

        return $this->postSignedJson($url, $body, $deliveryId, $signingSecret, 'Teams');
    }

    private function sendGenericWebhook(array $cfg, array $payload, string $deliveryId, ?string $signingSecret): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Webhook URL is not configured.', 'response_excerpt' => 'Webhook URL is not configured.'];
        }

        $body = [
            'source' => 'intelligent-ai-camera-hub',
            'delivery_id' => $deliveryId,
            'notification' => $payload,
        ];

        return $this->postSignedJson($url, $body, $deliveryId, $signingSecret, 'Webhook');
    }
}
