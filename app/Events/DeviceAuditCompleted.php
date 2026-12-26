<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DeviceAuditCompleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public ?string $connection = null;
    public string $broadcastQueue = 'broadcasts';

    public function __construct(
        public string $deviceId,
        public ?string $taskToken,
        public string $status,
        public ?array $summary = null,
        public ?string $error = null
    ) {
        $this->connection = app()->environment('testing') ? null : 'redis';
        $this->broadcastQueue = 'broadcasts';
    }

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('device-commands'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'DeviceAuditCompleted';
    }

    public function broadcastWith(): array
    {
        return [
            'device_id' => $this->deviceId,
            'task_token' => $this->taskToken,
            'status' => $this->status,
            'summary' => $this->summary,
            'error' => $this->error,
            'completed_at' => now()->toIso8601String(),
        ];
    }
}
