<?php

namespace App\Services;

use App\Jobs\SendExternalNotificationJob;
use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ExternalNotificationService
{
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

    /**
     * Queue delivery to all active external channels matching the notification's category & level.
     */
    public static function dispatchForNotification(
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = []
    ): int {
        try {
            if (! Schema::hasTable('notification_channels')) {
                return 0;
            }

            $channels = NotificationChannel::where('is_active', true)->get();
        } catch (\Throwable $e) {
            Log::debug("ExternalNotificationService: Skipped channel lookup: {$e->getMessage()}");
            return 0;
        }

        if ($channels->isEmpty()) {
            return 0;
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
        foreach ($channels as $channel) {
            if (! $channel->matchesNotification($payload['category'], $payload['level'])) {
                continue;
            }

            try {
                SendExternalNotificationJob::dispatch($channel->id, $payload);
                $dispatched++;
            } catch (\Throwable $e) {
                Log::warning("ExternalNotificationService: Failed to queue channel #{$channel->id}: {$e->getMessage()}");
            }
        }

        return $dispatched;
    }

    /**
     * Deliver a notification payload immediately to a single NotificationChannel.
     *
     * @return array{ok: bool, status_code: ?int, error: ?string}
     */
    public function sendToChannel(NotificationChannel $channel, array $payload): array
    {
        $cfg = is_array($channel->config) ? $channel->config : [];

        try {
            $result = match ($channel->driver) {
                NotificationChannel::DRIVER_DISCORD => $this->sendDiscord($cfg, $payload),
                NotificationChannel::DRIVER_TELEGRAM => $this->sendTelegram($cfg, $payload),
                NotificationChannel::DRIVER_SLACK => $this->sendSlack($cfg, $payload),
                NotificationChannel::DRIVER_TEAMS => $this->sendTeams($cfg, $payload),
                NotificationChannel::DRIVER_WEBHOOK => $this->sendGenericWebhook($cfg, $payload),
                default => ['ok' => false, 'status_code' => null, 'error' => "Unsupported driver: {$channel->driver}"],
            };
        } catch (\Throwable $e) {
            $result = [
                'ok' => false,
                'status_code' => null,
                'error' => $e->getMessage(),
            ];
        }

        $channel->forceFill([
            'last_sent_at' => now(),
            'last_status' => $result['ok'] ? 'sent' : 'failed',
            'last_error' => $result['ok'] ? null : mb_substr((string) ($result['error'] ?? 'Unknown error'), 0, 1000),
        ])->save();

        return $result;
    }

    private function sendDiscord(array $cfg, array $payload): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Discord webhook URL is not configured.'];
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

        $response = Http::timeout(10)->acceptJson()->post($url, $body);

        return [
            'ok' => $response->successful(),
            'status_code' => $response->status(),
            'error' => $response->successful() ? null : "Discord HTTP {$response->status()}: " . mb_substr($response->body(), 0, 300),
        ];
    }

    private function sendTelegram(array $cfg, array $payload): array
    {
        $token = trim((string) ($cfg['bot_token'] ?? ''));
        $chatId = trim((string) ($cfg['chat_id'] ?? ''));

        if ($token === '' || $chatId === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Telegram bot_token and chat_id are required.'];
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

        return [
            'ok' => $ok,
            'status_code' => $response->status(),
            'error' => $ok ? null : "Telegram HTTP {$response->status()}: " . mb_substr((string) ($response->json('description') ?? $response->body()), 0, 300),
        ];
    }

    private function sendSlack(array $cfg, array $payload): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Slack webhook URL is not configured.'];
        }

        $level = strtolower((string) ($payload['level'] ?? 'info'));
        $category = strtoupper((string) ($payload['category'] ?? 'system'));
        $emoji = self::LEVEL_EMOJIS[$level] ?? '🔔';

        $body = [
            'text' => "{$emoji} *{$payload['title']}* (`{$category}` / `" . strtoupper($level) . "`)\n{$payload['message']}",
        ];

        $response = Http::timeout(10)->post($url, $body);

        return [
            'ok' => $response->successful(),
            'status_code' => $response->status(),
            'error' => $response->successful() ? null : "Slack HTTP {$response->status()}: " . mb_substr($response->body(), 0, 300),
        ];
    }

    private function sendTeams(array $cfg, array $payload): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Microsoft Teams webhook URL is not configured.'];
        }

        $level = strtoupper((string) ($payload['level'] ?? 'INFO'));
        $category = strtoupper((string) ($payload['category'] ?? 'SYSTEM'));

        $body = [
            'text' => "**[{$category} · {$level}] {$payload['title']}**\n\n{$payload['message']}",
        ];

        $response = Http::timeout(10)->acceptJson()->post($url, $body);

        return [
            'ok' => $response->successful(),
            'status_code' => $response->status(),
            'error' => $response->successful() ? null : "Teams HTTP {$response->status()}: " . mb_substr($response->body(), 0, 300),
        ];
    }

    private function sendGenericWebhook(array $cfg, array $payload): array
    {
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return ['ok' => false, 'status_code' => null, 'error' => 'Webhook URL is not configured.'];
        }

        $response = Http::timeout(10)->acceptJson()->post($url, [
            'source' => 'intelligent-ai-camera-hub',
            'notification' => $payload,
        ]);

        return [
            'ok' => $response->successful(),
            'status_code' => $response->status(),
            'error' => $response->successful() ? null : "Webhook HTTP {$response->status()}: " . mb_substr($response->body(), 0, 300),
        ];
    }
}
