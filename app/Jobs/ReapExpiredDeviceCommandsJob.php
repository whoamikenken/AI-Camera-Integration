<?php

namespace App\Jobs;

use App\Events\DeviceCommandCompleted;
use App\Models\DeviceCommand;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ReapExpiredDeviceCommandsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 60;

    public function handle(): int
    {
        $cutoff = now()->subMinutes(2);

        $expired = DeviceCommand::with('device')
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNull('transport')
                    ->orWhere('transport', '!=', 'wan_reverse_poll');
            })
            ->where(function ($q) use ($cutoff) {
                $q->where('dispatched_at', '<', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff) {
                        $q2->whereNull('dispatched_at')
                            ->where('created_at', '<', $cutoff);
                    });
            })
            ->get();

        $reaped = 0;
        foreach ($expired as $command) {
            $command->markFailed(
                ['code' => 504, 'error' => 'Command acknowledgment timed out.'],
                'Command acknowledgment timed out.'
            );

            try {
                broadcast(new DeviceCommandCompleted($command));
            } catch (\Throwable $e) {
                Log::warning("ReapExpiredDeviceCommandsJob broadcast error for command #{$command->id}: " . $e->getMessage());
            }

            $reaped++;
        }

        if ($reaped > 0) {
            Log::info("ReapExpiredDeviceCommandsJob: Reaped {$reaped} expired pending device command(s).");
        }

        return $reaped;
    }
}
