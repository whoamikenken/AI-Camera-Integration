<?php

namespace App\Jobs;

use App\Models\NotificationChannel;
use App\Services\ExternalNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendExternalNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $channelId,
        public readonly array $payload
    ) {
        $this->onQueue('default');
    }

    public function handle(ExternalNotificationService $service): void
    {
        $channel = NotificationChannel::find($this->channelId);
        if (! $channel || ! $channel->is_active) {
            return;
        }

        $result = $service->sendToChannel($channel, $this->payload);
        if (! $result['ok']) {
            Log::warning("SendExternalNotificationJob: Channel #{$this->channelId} ({$channel->driver}) failed: {$result['error']}");
        }
    }
}
