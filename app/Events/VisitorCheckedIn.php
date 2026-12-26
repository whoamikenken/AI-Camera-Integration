<?php

namespace App\Events;

use App\Models\Visit;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VisitorCheckedIn implements ShouldBroadcast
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
        return 'VisitorCheckedIn';
    }

    public function broadcastWith(): array
    {
        $this->visit->loadMissing('visitor', 'host');
        $visitor = $this->visit->visitor;
        $host = $this->visit->host;
        $hostName = $host
            ? (trim("{$host->first_name} {$host->last_name}") ?: 'N/A')
            : 'N/A';

        return [
            'id' => $this->visit->id,
            'visitor_id' => $this->visit->visitor_id,
            'visitor_name' => $visitor ? trim("{$visitor->first_name} {$visitor->last_name}") : 'Unknown',
            'visitor_company' => $visitor?->company,
            'photo_url' => $visitor?->photo_url,
            'host_name' => $hostName,
            'purpose' => $this->visit->purpose,
            'badge_number' => $this->visit->badge_number,
            'check_in_time' => $this->visit->check_in_time ? $this->visit->check_in_time->toISOString() : now()->toISOString(),
            'expires_at' => $this->visit->expires_at?->toISOString(),
            'status' => $this->visit->status,
            'sync_status' => $this->visit->sync_status ?? Visit::SYNC_PENDING,
            'visitor' => $visitor ? [
                'id' => $visitor->id,
                'first_name' => $visitor->first_name,
                'last_name' => $visitor->last_name,
                'company' => $visitor->company,
                'photo_url' => $visitor->photo_url,
                'camera_person_sn' => $visitor->camera_person_sn,
            ] : null,
            'host' => $host ? [
                'id' => $host->id,
                'first_name' => $host->first_name,
                'last_name' => $host->last_name,
            ] : null,
        ];
    }
}
