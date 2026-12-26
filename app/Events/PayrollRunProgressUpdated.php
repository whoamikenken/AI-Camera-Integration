<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PayrollRunProgressUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int $runId,
        public string $status,
        public int $processedEmployees,
        public int $totalEmployees,
        public float $percentage,
        public int $blockingAnomaliesCount = 0
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('payroll'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'PayrollRunProgressUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'run_id' => $this->runId,
            'status' => $this->status,
            'processed_employees' => $this->processedEmployees,
            'total_employees' => $this->totalEmployees,
            'percentage' => $this->percentage,
            'blocking_anomalies_count' => $this->blockingAnomaliesCount,
        ];
    }
}
