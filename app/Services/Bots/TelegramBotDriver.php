<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TelegramBotDriver implements BotPlatformDriver
{
    public function platform(): string
    {
        return BotIntegration::PLATFORM_TELEGRAM;
    }

    public function verifyRequest(Request $request, BotIntegration $integration): bool
    {
        if (! $integration->is_active) {
            return false;
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $secret = trim((string) ($credentials['webhook_secret'] ?? ''));
        $headerSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($secret === '' || $headerSecret === '') {
            return false;
        }

        return hash_equals($secret, $headerSecret);
    }

    public function parseInbound(Request $request): InboundMessage
    {
        $payload = $request->json()->all();
        if (! is_array($payload)) {
            $payload = [];
        }

        $message = $payload['message'] ?? null;
        if (! is_array($message)) {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                eventType: 'ignored',
                rawPayload: $payload,
            );
        }

        $from = $message['from'] ?? null;
        if (! is_array($from) || ($from['is_bot'] ?? false) === true) {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                eventType: 'ignored',
                rawPayload: $payload,
            );
        }

        $platformUserId = (string) ($from['id'] ?? '');
        if ($platformUserId === '') {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                eventType: 'ignored',
                rawPayload: $payload,
            );
        }

        $chatId = isset($message['chat']['id']) ? (string) $message['chat']['id'] : $platformUserId;
        $username = isset($from['username']) && is_string($from['username']) && trim($from['username']) !== ''
            ? trim($from['username'])
            : null;
        $text = trim((string) ($message['text'] ?? ''));

        [$command, $args] = $this->parseCommandText($text);

        return new InboundMessage(
            platform: $this->platform(),
            platformUserId: $platformUserId,
            platformChatId: $chatId,
            platformUsername: $username,
            text: $text,
            command: $command,
            args: $args,
            eventType: 'message',
            rawPayload: $payload,
        );
    }

    public function reply(BotIntegration $integration, InboundMessage $inbound, string $message): void
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $token = trim((string) ($credentials['bot_token'] ?? ''));
        $chatId = trim((string) ($inbound->platformChatId ?: $inbound->platformUserId));

        if ($token === '' || $chatId === '') {
            return;
        }

        $escaped = $this->truncateRawToEscapedLimit($message, 4096, '…');

        $response = Http::timeout(10)
            ->acceptJson()
            ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $escaped,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ]);

        if (! $response->successful() || $response->json('ok') === false) {
            $desc = (string) ($response->json('description') ?? $response->body());
            throw new RuntimeException("Telegram reply failed (HTTP {$response->status()}): " . mb_substr($desc, 0, 300));
        }
    }

    public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $token = trim((string) ($credentials['bot_token'] ?? ''));
        $chatId = trim((string) ($subscription->platform_chat_id ?: $subscription->platform_user_id));

        if ($token === '' || $chatId === '') {
            return new DeliveryResult(
                ok: false,
                error: 'Telegram bot_token or recipient chat_id is missing.'
            );
        }

        $body = [
            'chat_id' => $chatId,
            'text' => $this->formatHtmlAlert($payload),
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ];

        if ($this->isValidHttpUrl($payload->hubUrl)) {
            $body['reply_markup'] = [
                'inline_keyboard' => [[
                    [
                        'text' => 'Open in Hub',
                        'url' => trim((string) $payload->hubUrl),
                    ],
                ]],
            ];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->post("https://api.telegram.org/bot{$token}/sendMessage", $body);
        } catch (\Throwable $e) {
            return new DeliveryResult(
                ok: false,
                error: mb_substr($e->getMessage(), 0, 500),
            );
        }

        $status = $response->status();
        $json = $response->json();
        $tgOk = is_array($json) ? ($json['ok'] ?? true) : true;
        $tgErrorCode = is_array($json) && isset($json['error_code']) ? (int) $json['error_code'] : null;
        $description = is_array($json) && isset($json['description']) ? (string) $json['description'] : $response->body();

        if ($response->successful() && $tgOk !== false) {
            return new DeliveryResult(
                ok: true,
                statusCode: $status,
                resolvedChatId: $chatId,
            );
        }

        $isBlocked = $status === 403
            || $tgErrorCode === 403
            || preg_match('/blocked|deactivated|chat not found/i', $description) === 1;

        $retryAfter = null;
        if ($status === 429 || $tgErrorCode === 429) {
            $rawRetry = is_array($json) ? data_get($json, 'parameters.retry_after') : null;
            if ($rawRetry !== null && is_numeric($rawRetry)) {
                $retryAfter = max(1, (int) ceil((float) $rawRetry));
            }
        }

        return new DeliveryResult(
            ok: false,
            statusCode: $status,
            error: "Telegram HTTP {$status}: " . mb_substr($description, 0, 300),
            blockedBot: $isBlocked,
            retryAfterSeconds: $retryAfter,
            resolvedChatId: $chatId,
        );
    }

    public function registerWebhook(BotIntegration $integration): void
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $token = trim((string) ($credentials['bot_token'] ?? ''));
        $secret = trim((string) ($credentials['webhook_secret'] ?? ''));

        if ($token === '' || $secret === '') {
            $message = 'Telegram bot_token and webhook_secret are required to register webhook.';
            $integration->forceFill(['last_webhook_error' => $message])->save();
            throw new RuntimeException($message);
        }

        $webhookUrl = BotIntegration::webhookUrlForPlatform($this->platform());

        $response = Http::timeout(10)
            ->acceptJson()
            ->post("https://api.telegram.org/bot{$token}/setWebhook", [
                'url' => $webhookUrl,
                'secret_token' => $secret,
                'allowed_updates' => ['message'],
            ]);

        if (! $response->successful() || $response->json('ok') === false) {
            $desc = (string) ($response->json('description') ?? $response->body());
            $error = "Telegram setWebhook failed (HTTP {$response->status()}): " . mb_substr($desc, 0, 300);
            $integration->forceFill(['last_webhook_error' => $error])->save();
            throw new RuntimeException($error);
        }

        $integration->forceFill([
            'webhook_registered_at' => now(),
            'last_webhook_error' => null,
        ])->save();
    }

    /**
     * @return array{0: ?string, 1: array<int, string>}
     */
    private function parseCommandText(string $text): array
    {
        $trimmed = trim($text);
        if ($trimmed === '' || ! str_starts_with($trimmed, '/')) {
            return [null, []];
        }

        $parts = preg_split('/\s+/', $trimmed);
        if (! is_array($parts) || empty($parts)) {
            return [null, []];
        }

        $rawCmd = substr($parts[0], 1);
        if (str_contains($rawCmd, '@')) {
            $rawCmd = explode('@', $rawCmd, 2)[0];
        }

        $cmd = strtolower(trim($rawCmd));
        $args = array_values(array_filter(
            array_map('trim', array_slice($parts, 1)),
            fn (string $arg) => $arg !== ''
        ));

        if ($cmd === 'start') {
            if (isset($args[0]) && $args[0] !== '') {
                return ['verify', [$args[0]]];
            }

            return ['help', []];
        }

        if (in_array($cmd, ['help', 'verify', 'status', 'mute', 'unmute', 'unlink'], true)) {
            return [$cmd, $args];
        }

        return [null, $args];
    }

    private function formatHtmlAlert(AlertPayload $payload, string $timezone = 'Asia/Manila'): string
    {
        $maxTotalLength = 4096;

        try {
            $tz = $timezone !== '' ? $timezone : 'Asia/Manila';
            $dt = $payload->timestamp
                ? Carbon::parse($payload->timestamp)->timezone($tz)
                : now($tz);
        } catch (\Throwable) {
            $tz = 'Asia/Manila';
            $dt = now($tz);
        }

        $headerLine1 = "{$payload->emoji()} <b>" . $this->truncateRawToEscapedLimit($payload->title, 512, '…') . '</b>';
        $headerLine2 = '<i>[' . $this->escapeHtml(strtoupper($payload->category))
            . ' · ' . $this->escapeHtml(strtoupper($payload->level))
            . '] — ' . $this->escapeHtml($dt->format('Y-m-d H:i'))
            . ' (' . $this->escapeHtml($tz) . ')</i>';

        $metaLines = [];
        $metaCount = 0;
        foreach ($payload->meta as $key => $value) {
            if ($metaCount >= 6) {
                break;
            }
            $label = ucwords(str_replace('_', ' ', (string) $key));
            $escapedLabel = $this->truncateRawToEscapedLimit($label, 128, '…');
            $escapedValue = $this->truncateRawToEscapedLimit((string) $value, 256, '…');
            $metaLines[] = '• <b>' . $escapedLabel . ':</b> ' . $escapedValue;
            $metaCount++;
        }

        $hubLine = $this->isValidHttpUrl($payload->hubUrl)
            ? '🔗 Open in Hub: ' . $this->escapeHtml(trim((string) $payload->hubUrl))
            : null;

        $buildFixedLines = static function (array $metas, ?string $hub) use ($headerLine1, $headerLine2): array {
            $fixed = [$headerLine1, $headerLine2, ...$metas];
            if ($hub !== null) {
                $fixed[] = $hub;
            }

            return $fixed;
        };

        $fixedJoined = implode("\n", $buildFixedLines($metaLines, $hubLine));
        while (! empty($metaLines) && mb_strlen($fixedJoined) > $maxTotalLength - 16) {
            array_pop($metaLines);
            $fixedJoined = implode("\n", $buildFixedLines($metaLines, $hubLine));
        }

        if (mb_strlen($fixedJoined) > $maxTotalLength) {
            $hubLine = null;
            $fixedJoined = implode("\n", $buildFixedLines($metaLines, null));
        }

        $overheadWithNewline = mb_strlen($fixedJoined) + 1;
        $messageBudget = max(0, $maxTotalLength - $overheadWithNewline);
        $messageLine = $this->truncateRawToEscapedLimit($payload->message, $messageBudget, '…');

        $finalLines = [$headerLine1, $headerLine2];
        if ($messageLine !== '') {
            $finalLines[] = $messageLine;
        }
        foreach ($metaLines as $metaLine) {
            $finalLines[] = $metaLine;
        }
        if ($hubLine !== null) {
            $finalLines[] = $hubLine;
        }

        return implode("\n", $finalLines);
    }

    private function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function truncateRawToEscapedLimit(string $raw, int $maxEscapedLength, string $ellipsis = ''): string
    {
        if ($maxEscapedLength <= 0 || $raw === '') {
            return '';
        }

        $fullEscaped = $this->escapeHtml($raw);
        if (mb_strlen($fullEscaped) <= $maxEscapedLength) {
            return $fullEscaped;
        }

        $effectiveEllipsis = ($ellipsis !== '' && mb_strlen($this->escapeHtml($ellipsis)) < $maxEscapedLength)
            ? $ellipsis
            : '';

        $low = 0;
        $high = min(mb_strlen($raw), $maxEscapedLength);
        $best = $this->escapeHtml($effectiveEllipsis);

        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);
            $candidate = $this->escapeHtml(mb_substr($raw, 0, $mid) . $effectiveEllipsis);

            if (mb_strlen($candidate) <= $maxEscapedLength) {
                $best = $candidate;
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $best;
    }

    private function isValidHttpUrl(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }
}
