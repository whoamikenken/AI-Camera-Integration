<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SodiumException;

class DiscordBotDriver implements BotPlatformDriver
{
    public function platform(): string
    {
        return BotIntegration::PLATFORM_DISCORD;
    }

    public function verifyRequest(Request $request, BotIntegration $integration): bool
    {
        if (! $integration->is_active) {
            return false;
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $publicKeyHex = trim((string) ($credentials['public_key'] ?? ''));
        $signatureHex = trim((string) $request->header('X-Signature-Ed25519', ''));
        $timestamp = trim((string) $request->header('X-Signature-Timestamp', ''));

        if ($publicKeyHex === '' || $signatureHex === '' || $timestamp === '') {
            return false;
        }

        if (! preg_match('/^\d+$/', $timestamp)) {
            return false;
        }

        $tolerance = max(1, (int) config('bots.discord_timestamp_tolerance_seconds', 300));
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        if (! ctype_xdigit($signatureHex) || ! ctype_xdigit($publicKeyHex)) {
            return false;
        }

        $signature = @hex2bin($signatureHex);
        $publicKey = @hex2bin($publicKeyHex);

        if (
            $signature === false
            || $publicKey === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        ) {
            return false;
        }

        $rawBody = $request->getContent();

        try {
            return sodium_crypto_sign_verify_detached($signature, $timestamp . $rawBody, $publicKey);
        } catch (SodiumException) {
            return false;
        }
    }

    public function parseInbound(Request $request): InboundMessage
    {
        $payload = $request->json()->all();
        if (! is_array($payload)) {
            $payload = [];
        }

        $type = (int) ($payload['type'] ?? 0);
        $interactionId = isset($payload['id']) ? (string) $payload['id'] : null;
        $interactionToken = isset($payload['token']) ? (string) $payload['token'] : null;

        if ($type === 1) {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                interactionToken: $interactionToken,
                interactionId: $interactionId,
                isPing: true,
                eventType: 'ping',
                rawPayload: $payload,
            );
        }

        if ($type !== 2) {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                interactionToken: $interactionToken,
                interactionId: $interactionId,
                isPing: false,
                eventType: 'ignored',
                rawPayload: $payload,
            );
        }

        $platformUserId = (string) (data_get($payload, 'member.user.id') ?? data_get($payload, 'user.id') ?? '');
        $username = data_get($payload, 'member.user.username') ?? data_get($payload, 'user.username');
        $platformUsername = is_string($username) && trim($username) !== '' ? trim($username) : null;

        $rawName = strtolower(trim((string) data_get($payload, 'data.name', '')));
        $command = $rawName !== '' ? $rawName : null;

        $args = [];
        $options = data_get($payload, 'data.options', []);
        if (is_array($options)) {
            foreach ($options as $option) {
                if (! is_array($option) || ! array_key_exists('value', $option) || $option['value'] === null) {
                    continue;
                }
                $val = trim((string) $option['value']);
                if ($val !== '') {
                    $args[] = $val;
                }
            }
        }

        $text = $command !== null
            ? '/' . $command . (! empty($args) ? ' ' . implode(' ', $args) : '')
            : '';

        return new InboundMessage(
            platform: $this->platform(),
            platformUserId: $platformUserId,
            platformChatId: null,
            platformUsername: $platformUsername,
            text: $text,
            command: $command,
            args: $args,
            interactionToken: $interactionToken,
            interactionId: $interactionId,
            isPing: false,
            eventType: 'application_command',
            rawPayload: $payload,
        );
    }

    public function reply(BotIntegration $integration, InboundMessage $inbound, string $message): void
    {
        // Discord slash command interactions receive synchronous ephemeral JSON (type: 4, flags: 64)
        // directly from BotWebhookController within Discord's 3-second deadline.
    }

    public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $botToken = trim((string) ($credentials['bot_token'] ?? ''));

        if ($botToken === '') {
            return new DeliveryResult(
                ok: false,
                error: 'Discord bot_token is not configured.'
            );
        }

        $dmChannelId = trim((string) ($subscription->platform_chat_id ?? ''));

        if ($dmChannelId === '') {
            try {
                $channelResponse = Http::timeout(10)
                    ->acceptJson()
                    ->withHeaders([
                        'Authorization' => 'Bot ' . $botToken,
                    ])
                    ->post('https://discord.com/api/v10/users/@me/channels', [
                        'recipient_id' => $subscription->platform_user_id,
                    ]);
            } catch (\Throwable $e) {
                return new DeliveryResult(
                    ok: false,
                    error: mb_substr($e->getMessage(), 0, 500),
                );
            }

            if (! $channelResponse->successful()) {
                return $this->mapFailureResult($channelResponse->status(), $channelResponse->json(), $channelResponse->body(), null);
            }

            $dmChannelId = trim((string) $channelResponse->json('id', ''));
            if ($dmChannelId === '') {
                return new DeliveryResult(
                    ok: false,
                    statusCode: $channelResponse->status(),
                    error: 'Discord DM channel response did not include an id.'
                );
            }
        }

        $fields = [
            ['name' => 'Category', 'value' => strtoupper($payload->category), 'inline' => true],
            ['name' => 'Severity', 'value' => strtoupper($payload->level), 'inline' => true],
        ];

        $metaCount = 0;
        foreach ($payload->meta as $key => $value) {
            if ($metaCount >= 6) {
                break;
            }
            $fields[] = [
                'name' => ucwords(str_replace('_', ' ', (string) $key)),
                'value' => mb_substr((string) $value, 0, 256),
                'inline' => true,
            ];
            $metaCount++;
        }

        $body = [
            'embeds' => [[
                'title' => "{$payload->emoji()} " . mb_substr($payload->title, 0, 240),
                'description' => mb_substr($payload->message, 0, 4000),
                'color' => $payload->discordColor(),
                'fields' => $fields,
                'footer' => ['text' => 'Intelligent AI Camera Hub'],
                'timestamp' => $payload->timestamp ?? now()->toISOString(),
            ]],
        ];

        if ($this->isValidHttpUrl($payload->hubUrl)) {
            $body['components'] = [[
                'type' => 1,
                'components' => [[
                    'type' => 2,
                    'style' => 5,
                    'label' => 'Open in Hub',
                    'url' => trim((string) $payload->hubUrl),
                ]],
            ]];
        }

        try {
            $messageResponse = Http::timeout(10)
                ->acceptJson()
                ->withHeaders([
                    'Authorization' => 'Bot ' . $botToken,
                ])
                ->post("https://discord.com/api/v10/channels/{$dmChannelId}/messages", $body);
        } catch (\Throwable $e) {
            return new DeliveryResult(
                ok: false,
                error: mb_substr($e->getMessage(), 0, 500),
                resolvedChatId: $dmChannelId,
            );
        }

        if ($messageResponse->successful()) {
            return new DeliveryResult(
                ok: true,
                statusCode: $messageResponse->status(),
                resolvedChatId: $dmChannelId,
            );
        }

        return $this->mapFailureResult($messageResponse->status(), $messageResponse->json(), $messageResponse->body(), $dmChannelId);
    }

    public function registerWebhook(BotIntegration $integration): void
    {
        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $applicationId = trim((string) ($credentials['application_id'] ?? ''));
        $botToken = trim((string) ($credentials['bot_token'] ?? ''));

        if ($applicationId === '' || $botToken === '') {
            $message = 'Discord application_id and bot_token are required to register slash commands.';
            $integration->forceFill(['last_webhook_error' => $message])->save();
            throw new RuntimeException($message);
        }

        $commands = [
            [
                'name' => 'help',
                'description' => 'Show instructions for linking your Intelligent AI Camera Hub admin account',
                'type' => 1,
            ],
            [
                'name' => 'verify',
                'description' => 'Verify your Discord account with a one-time Hub pairing code',
                'type' => 1,
                'options' => [[
                    'name' => 'code',
                    'description' => 'Pairing code generated in the Hub (HUB-XXXX-XX)',
                    'type' => 3,
                    'required' => true,
                ]],
            ],
            [
                'name' => 'status',
                'description' => 'Show your linked Hub account, role, categories, and mute status',
                'type' => 1,
            ],
            [
                'name' => 'mute',
                'description' => 'Temporarily mute non-critical Hub alerts',
                'type' => 1,
                'options' => [[
                    'name' => 'duration',
                    'description' => 'Mute duration (defaults to 8h)',
                    'type' => 3,
                    'required' => false,
                    'choices' => [
                        ['name' => '1 hour', 'value' => '1h'],
                        ['name' => '8 hours', 'value' => '8h'],
                        ['name' => '24 hours', 'value' => '24h'],
                    ],
                ]],
            ],
            [
                'name' => 'unmute',
                'description' => 'Resume Hub alerts immediately',
                'type' => 1,
            ],
            [
                'name' => 'unlink',
                'description' => 'Unlink your Discord account from Hub admin alerts',
                'type' => 1,
            ],
        ];

        $response = Http::timeout(15)
            ->acceptJson()
            ->withHeaders([
                'Authorization' => 'Bot ' . $botToken,
            ])
            ->put("https://discord.com/api/v10/applications/{$applicationId}/commands", $commands);

        if (! $response->successful()) {
            $error = "Discord command registration failed (HTTP {$response->status()}): " . mb_substr($response->body(), 0, 300);
            $integration->forceFill(['last_webhook_error' => $error])->save();
            throw new RuntimeException($error);
        }

        $integration->forceFill([
            'webhook_registered_at' => now(),
            'last_webhook_error' => null,
        ])->save();
    }

    /**
     * @param  mixed  $json
     */
    private function mapFailureResult(int $status, mixed $json, string $rawBody, ?string $resolvedChatId): DeliveryResult
    {
        $errorCode = is_array($json) && isset($json['code']) ? (int) $json['code'] : null;
        $message = is_array($json) && isset($json['message']) ? (string) $json['message'] : $rawBody;

        $isBlocked = $status === 403 && $errorCode === 50007;

        $retryAfter = null;
        if ($status === 429 && is_array($json) && isset($json['retry_after']) && is_numeric($json['retry_after'])) {
            $retryAfter = max(1, (int) ceil((float) $json['retry_after']));
        }

        return new DeliveryResult(
            ok: false,
            statusCode: $status,
            error: "Discord HTTP {$status}: " . mb_substr($message, 0, 300),
            blockedBot: $isBlocked,
            retryAfterSeconds: $retryAfter,
            resolvedChatId: $resolvedChatId,
        );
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
