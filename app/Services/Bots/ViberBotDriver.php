<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ViberBotDriver implements BotPlatformDriver
{
    public function platform(): string
    {
        return BotIntegration::PLATFORM_VIBER;
    }

    public function verifyRequest(Request $request, BotIntegration $integration): bool
    {
        if (! config('bots.viber.enabled', true) || ! $integration->is_active) {
            return false;
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $authToken = trim((string) ($credentials['auth_token'] ?? ''));
        $sigHeader = strtolower(trim((string) $request->header('X-Viber-Content-Signature', '')));

        if ($authToken === '' || $sigHeader === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $authToken);

        return hash_equals($expected, $sigHeader);
    }

    public function parseInbound(Request $request): InboundMessage
    {
        $payload = $request->json()->all();
        if (! is_array($payload)) {
            $payload = [];
        }

        $event = strtolower(trim((string) ($payload['event'] ?? '')));

        if ($event === 'webhook') {
            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: '',
                platformChatId: null,
                platformUsername: null,
                text: '',
                command: null,
                args: [],
                eventType: 'webhook_ping',
                rawPayload: $payload,
            );
        }

        if ($event === 'conversation_started') {
            $user = is_array($payload['user'] ?? null) ? $payload['user'] : [];
            $userId = trim((string) ($user['id'] ?? ''));
            $username = isset($user['name']) && is_string($user['name']) && trim($user['name']) !== ''
                ? trim($user['name'])
                : null;

            return new InboundMessage(
                platform: $this->platform(),
                platformUserId: $userId,
                platformChatId: $userId !== '' ? $userId : null,
                platformUsername: $username,
                text: '/help',
                command: 'help',
                args: [],
                eventType: $userId !== '' ? 'conversation_started' : 'ignored',
                rawPayload: $payload,
            );
        }

        if ($event !== 'message') {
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

        $sender = is_array($payload['sender'] ?? null) ? $payload['sender'] : [];
        $userId = trim((string) ($sender['id'] ?? ''));
        if ($userId === '') {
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

        $username = isset($sender['name']) && is_string($sender['name']) && trim($sender['name']) !== ''
            ? trim($sender['name'])
            : null;
        $text = trim((string) data_get($payload, 'message.text', ''));
        [$command, $args] = $this->parseCommandText($text);

        return new InboundMessage(
            platform: $this->platform(),
            platformUserId: $userId,
            platformChatId: $userId,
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
        if (! config('bots.viber.enabled', true) || ! $integration->is_active) {
            return;
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $authToken = trim((string) ($credentials['auth_token'] ?? ''));
        $receiver = trim($inbound->platformUserId);

        if ($authToken === '' || $receiver === '') {
            return;
        }

        $body = [
            'receiver' => $receiver,
            'type' => 'text',
            'text' => $message,
        ];

        if ($inbound->eventType === 'conversation_started' || $inbound->command === 'help') {
            $body['keyboard'] = $this->quickReplyKeyboard();
        }

        $response = Http::timeout(10)
            ->acceptJson()
            ->withHeaders([
                'X-Viber-Auth-Token' => $authToken,
            ])
            ->post('https://chatapi.viber.com/pa/send_message', $body);

        if (! $response->successful() || (int) $response->json('status', 0) !== 0) {
            $statusMsg = (string) ($response->json('status_message') ?? $response->body());
            throw new RuntimeException("Viber reply failed (HTTP {$response->status()}): " . mb_substr($statusMsg, 0, 300));
        }
    }

    public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult
    {
        if (! config('bots.viber.enabled', true) || ! $integration->is_active) {
            return new DeliveryResult(
                ok: false,
                error: 'Viber integration is disabled or unconfigured.'
            );
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $authToken = trim((string) ($credentials['auth_token'] ?? ''));
        $receiver = trim((string) ($subscription->platform_user_id ?: $subscription->platform_chat_id));

        if ($authToken === '' || $receiver === '') {
            return new DeliveryResult(
                ok: false,
                error: 'Viber integration is disabled or unconfigured.'
            );
        }

        $body = [
            'receiver' => $receiver,
            'type' => 'text',
            'text' => $payload->formattedText(),
        ];

        if ($this->isValidHttpUrl($payload->hubUrl)) {
            $body['keyboard'] = [
                'Type' => 'keyboard',
                'DefaultHeight' => false,
                'Buttons' => [[
                    'Columns' => 6,
                    'Rows' => 1,
                    'ActionType' => 'open-url',
                    'ActionBody' => trim((string) $payload->hubUrl),
                    'Text' => 'Open in Hub',
                ]],
            ];
        }

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->withHeaders([
                    'X-Viber-Auth-Token' => $authToken,
                ])
                ->post('https://chatapi.viber.com/pa/send_message', $body);
        } catch (\Throwable $e) {
            return new DeliveryResult(
                ok: false,
                error: mb_substr($e->getMessage(), 0, 500),
            );
        }

        $httpStatus = $response->status();
        $json = $response->json();
        $viberStatus = is_array($json) && isset($json['status']) ? (int) $json['status'] : 0;
        $statusMessage = is_array($json) && isset($json['status_message'])
            ? (string) $json['status_message']
            : $response->body();

        if ($response->successful() && $viberStatus === 0) {
            return new DeliveryResult(
                ok: true,
                statusCode: $httpStatus,
                resolvedChatId: $receiver,
            );
        }

        $isBlocked = in_array($viberStatus, [5, 6], true)
            || preg_match('/receiverNotSubscribed|notSubscribed|userNotSubscribed/i', $statusMessage) === 1;

        $retryAfter = null;
        if ($httpStatus === 429 && is_array($json) && isset($json['retry_after']) && is_numeric($json['retry_after'])) {
            $retryAfter = max(1, (int) ceil((float) $json['retry_after']));
        }

        return new DeliveryResult(
            ok: false,
            statusCode: $httpStatus,
            error: "Viber HTTP {$httpStatus} (status {$viberStatus}): " . mb_substr($statusMessage, 0, 300),
            blockedBot: $isBlocked,
            retryAfterSeconds: $retryAfter,
            resolvedChatId: $receiver,
        );
    }

    public function registerWebhook(BotIntegration $integration): void
    {
        if (! config('bots.viber.enabled', true)) {
            $message = 'Viber integration is globally disabled.';
            $integration->forceFill(['last_webhook_error' => $message])->save();
            throw new RuntimeException($message);
        }

        $credentials = is_array($integration->credentials) ? $integration->credentials : [];
        $authToken = trim((string) ($credentials['auth_token'] ?? ''));

        if ($authToken === '') {
            $message = 'Viber auth_token is required to register webhook.';
            $integration->forceFill(['last_webhook_error' => $message])->save();
            throw new RuntimeException($message);
        }

        $webhookUrl = BotIntegration::webhookUrlForPlatform($this->platform());

        $response = Http::timeout(10)
            ->acceptJson()
            ->withHeaders([
                'X-Viber-Auth-Token' => $authToken,
            ])
            ->post('https://chatapi.viber.com/pa/set_webhook', [
                'url' => $webhookUrl,
                'event_types' => [
                    'delivered',
                    'seen',
                    'failed',
                    'subscribed',
                    'unsubscribed',
                    'conversation_started',
                ],
            ]);

        $viberStatus = (int) $response->json('status', 0);
        if (! $response->successful() || $viberStatus !== 0) {
            $statusMsg = (string) ($response->json('status_message') ?? $response->body());
            $error = "Viber set_webhook failed (HTTP {$response->status()}): " . mb_substr($statusMsg, 0, 300);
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
        if ($trimmed === '') {
            return [null, []];
        }

        $parts = preg_split('/\s+/', $trimmed);
        if (! is_array($parts) || empty($parts)) {
            return [null, []];
        }

        $rawCmd = ltrim($parts[0], '/');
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

    /**
     * @return array<string, mixed>
     */
    private function quickReplyKeyboard(): array
    {
        $buttons = [
            ['label' => 'Help', 'action' => 'help'],
            ['label' => 'Status', 'action' => 'status'],
            ['label' => 'Mute 8h', 'action' => 'mute 8h'],
            ['label' => 'Unmute', 'action' => 'unmute'],
            ['label' => 'Unlink', 'action' => 'unlink'],
        ];

        return [
            'Type' => 'keyboard',
            'DefaultHeight' => false,
            'Buttons' => array_map(fn (array $btn) => [
                'Columns' => 2,
                'Rows' => 1,
                'ActionType' => 'reply',
                'ActionBody' => $btn['action'],
                'Text' => $btn['label'],
            ], $buttons),
        ];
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
