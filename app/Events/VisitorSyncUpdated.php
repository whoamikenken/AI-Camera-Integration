<?php

namespace App\Events;

use App\Models\Visit;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VisitorSyncUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $broadcastQueue = 'broadcasts';

    public function __construct(public Visit $visit)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('visitors'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'VisitorSyncUpdated';
    }

    public function broadcastWith(): array
    {
        $visitor = $this->visit->visitor;

        return [
            'id' => $this->visit->id,
            'visit_id' => $this->visit->id,
            'visitor_id' => $this->visit->visitor_id,
            'visitor_name' => $visitor?->name ?? 'Visitor',
            'badge_number' => $this->visit->badge_number,
            'status' => $this->visit->status,
            'sync_status' => $this->visit->sync_status,
            'sync_error' => $this->visit->sync_error,
            'camera_person_sn' => $visitor?->camera_person_sn,
            'synced_at' => $this->visit->synced_at?->toISOString(),
            'revoked_at' => $this->visit->revoked_at?->toISOString(),
            'expires_at' => $this->visit->expires_at?->toISOString(),
            'overstay_alerted_at' => $this->visit->overstay_alerted_at?->toISOString(),
        ];
    }
}
