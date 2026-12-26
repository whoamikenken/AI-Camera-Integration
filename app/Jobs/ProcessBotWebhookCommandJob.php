<?php

namespace App\Jobs;

use App\Models\BotIntegration;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\BotCommandRouter;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\InboundMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessBotWebhookCommandJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [5, 15, 45];

    /**
     * @param  array<string, mixed>  $inboundData
     */
    public function __construct(
        public readonly int $integrationId,
        public readonly string $platform,
        public readonly array $inboundData,
    ) {
        $this->onQueue('bot-notifications');
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeInbound(InboundMessage $inbound): array
    {
        return [
            'platform' => $inbound->platform,
            'platformUserId' => $inbound->platformUserId,
            'platformChatId' => $inbound->platformChatId,
            'platformUsername' => $inbound->platformUsername,
            'text' => $inbound->text,
            'command' => $inbound->command,
            'args' => $inbound->args,
            'interactionToken' => $inbound->interactionToken,
            'interactionId' => $inbound->interactionId,
            'isPing' => $inbound->isPing,
            'eventType' => $inbound->eventType,
        ];
    }

    public function handle(BotDriverManager $driverManager, BotCommandRouter $router): void
    {
        $integration = BotIntegration::find($this->integrationId);
        if (! $integration || ! $integration->is_active) {
            return;
        }

        $inbound = new InboundMessage(
            platform: (string) ($this->inboundData['platform'] ?? $this->platform),
            platformUserId: (string) ($this->inboundData['platformUserId'] ?? ''),
            platformChatId: isset($this->inboundData['platformChatId']) ? (string) $this->inboundData['platformChatId'] : null,
            platformUsername: isset($this->inboundData['platformUsername']) ? (string) $this->inboundData['platformUsername'] : null,
            text: (string) ($this->inboundData['text'] ?? ''),
            command: isset($this->inboundData['command']) ? (string) $this->inboundData['command'] : null,
            args: is_array($this->inboundData['args'] ?? null) ? $this->inboundData['args'] : [],
            interactionToken: isset($this->inboundData['interactionToken']) ? (string) $this->inboundData['interactionToken'] : null,
            interactionId: isset($this->inboundData['interactionId']) ? (string) $this->inboundData['interactionId'] : null,
            isPing: (bool) ($this->inboundData['isPing'] ?? false),
            eventType: (string) ($this->inboundData['eventType'] ?? 'message'),
            rawPayload: [],
        );

        $replyText = $router->handle($integration, $inbound);

        if (in_array(strtolower((string) $inbound->command), ['verify', 'mute', 'unmute', 'unlink'], true)) {
            AdminBotNotificationService::invalidateSubscriptionsCache();
        }

        try {
            $driverManager->driver($this->platform)->reply($integration, $inbound, $replyText);
        } catch (\Throwable $e) {
            Log::warning("ProcessBotWebhookCommandJob: Failed to send {$this->platform} reply: {$e->getMessage()}");
        }
    }
}
