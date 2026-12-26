<?php

namespace App\Events;

use App\Models\AccessLog;
use App\Models\Visit;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VisitorDetected implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $broadcastQueue = 'broadcasts';

    public function __construct(
        public AccessLog $log,
        public ?Visit $visit = null
    ) {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('visitors'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'VisitorDetected';
    }

    public function broadcastWith(): array
    {
        $visit = $this->visit;
        $visitor = $visit?->visitor ?? $this->log->visitor;

        return [
            'access_log_id' => $this->log->id,
            'visitor_id' => $this->log->visitor_id ?? $visitor?->id,
            'visit_id' => $this->log->visit_id ?? $visit?->id,
            'visitor_name' => $visitor?->name ?? $this->log->person_name ?? 'Visitor',
            'badge_number' => $visit?->badge_number,
            'device_id' => $this->log->device_id,
            'device_name' => $this->log->device?->name ?? $this->log->device_id,
            'similarity' => $this->log->similarity !== null ? (float) $this->log->similarity : null,
            'verify_status' => $this->log->verify_status,
            'snap_pic_url' => $this->log->snap_pic_url,
            'captured_at' => $this->log->captured_at ? $this->log->captured_at->toISOString() : now()->toISOString(),
        ];
    }
}
