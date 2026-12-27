<?php

namespace App\Events;

use App\Models\EmergencyEvent;
use App\Models\MusterCheckin;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EmergencyAlertBroadcasted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $broadcastQueue = 'broadcasts';

    /**
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public EmergencyEvent $emergencyEvent,
        public string $action = 'triggered',
        public array $summary = [],
        public ?MusterCheckin $checkin = null,
    ) {
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('emergency-muster'),
            new PrivateChannel('alerts'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'EmergencyAlertBroadcasted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $event = $this->emergencyEvent->loadMissing(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name']);

        return [
            'action' => $this->action,
            'event' => [
                'id' => $event->id,
                'organization_id' => $event->organization_id,
                'location_id' => $event->location_id,
                'location_name' => $event->location?->name ?? 'All Locations',
                'type' => $event->type,
                'status' => $event->status,
                'notes' => $event->notes,
                'triggered_by' => $event->triggered_by,
                'triggered_by_name' => $event->triggeredBy?->name,
                'triggered_at' => $event->triggered_at?->toISOString(),
                'resolved_by' => $event->resolved_by,
                'resolved_by_name' => $event->resolvedBy?->name,
                'resolved_at' => $event->resolved_at?->toISOString(),
            ],
            'summary' => $this->summary,
            'checkin' => $this->checkin ? [
                'id' => $this->checkin->id,
                'emergency_event_id' => $this->checkin->emergency_event_id,
                'subject_type' => $this->checkin->subject_type,
                'subject_id' => $this->checkin->subject_id,
                'status' => $this->checkin->status,
                'accounted_by' => $this->checkin->accounted_by,
                'accounted_at' => $this->checkin->accounted_at?->toISOString(),
                'notes' => $this->checkin->notes,
            ] : null,
            'timestamp' => now()->toISOString(),
        ];
    }
}
