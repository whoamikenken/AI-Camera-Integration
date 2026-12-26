<?php

namespace App\Jobs;

use App\Events\VisitorSyncUpdated;
use App\Models\Visit;
use App\Services\NotificationService;
use App\Services\VisitorSyncService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExpireNoShowVisitsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(?VisitorSyncService $visitorSyncService = null): void
    {
        $visitorSyncService = $visitorSyncService ?? app(VisitorSyncService::class);
        $startOfToday = Carbon::today()->startOfDay();

        $abandonedVisits = Visit::with('visitor')
            ->where('status', 'expected')
            ->whereNotNull('expected_arrival')
            ->where('expected_arrival', '<', $startOfToday)
            ->get();

        if ($abandonedVisits->isEmpty()) {
            return;
        }

        foreach ($abandonedVisits as $visit) {
            // Revoke any pre-provisioned edge face credentials
            if ($visit->personnel_id) {
                $visitorSyncService->revokeVisitorFace($visit);
            }

            $visit->update([
                'status' => 'no_show',
            ]);

            $freshVisit = $visit->fresh(['visitor']);
            $visitorName = $freshVisit->visitor?->name ?: "Visitor #{$visit->id}";

            NotificationService::notifyRoles(
                ['super-admin', 'admin', 'receptionist'],
                'Scheduled Visit Marked No-Show',
                "{$visitorName} did not arrive for their scheduled visit and was marked no_show.",
                'info',
                'visitor',
                '#visitors',
                ['visit_id' => $visit->id, 'visitor_id' => $visit->visitor_id]
            );

            try {
                broadcast(new VisitorSyncUpdated($freshVisit));
            } catch (\Throwable $e) {
                Log::warning("ExpireNoShowVisitsJob: Failed to broadcast VisitorSyncUpdated for visit #{$visit->id}: " . $e->getMessage());
            }
        }

        VisitorSyncService::invalidateStatsCache();
        Log::info("ExpireNoShowVisitsJob: Expired {$abandonedVisits->count()} abandoned visits to no_show status.");
    }
}
