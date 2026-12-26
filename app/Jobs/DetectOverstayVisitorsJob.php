<?php

namespace App\Jobs;

use App\Events\DeviceAlertReceived;
use App\Events\VisitorSyncUpdated;
use App\Models\Device;
use App\Models\DeviceAlert;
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

class DetectOverstayVisitorsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(?VisitorSyncService $visitorSyncService = null): void
    {
        $visitorSyncService = $visitorSyncService ?? app(VisitorSyncService::class);
        $now = Carbon::now();
        // 15-minute grace threshold when only expected_departure (no hard expires_at) is set
        $graceCutoff = $now->copy()->subMinutes(15);

        $overstayedVisits = Visit::where('status', 'checked_in')
            ->whereNull('overstay_alerted_at')
            ->where(function ($q) use ($now, $graceCutoff) {
                $q->where(function ($sub) use ($now) {
                    $sub->whereNotNull('expires_at')
                        ->where('expires_at', '<=', $now);
                })->orWhere(function ($sub) use ($graceCutoff) {
                    $sub->whereNull('expires_at')
                        ->whereNotNull('expected_departure')
                        ->where('expected_departure', '<=', $graceCutoff);
                });
            })
            ->with(['visitor', 'host', 'personnel'])
            ->get();

        if ($overstayedVisits->isEmpty()) {
            return;
        }

        foreach ($overstayedVisits as $visit) {
            $visit->update([
                'status' => 'overstayed',
                'overstay_alerted_at' => now(),
            ]);

            // Auto-revoke temporary camera whitelist on expiry if still provisioned
            if ($visit->expires_at && $visit->expires_at->lte($now) && ($visit->personnel_id || $visit->sync_status === Visit::SYNC_SYNCED)) {
                try {
                    $visitorSyncService->revokeVisitorFace($visit);
                } catch (\Throwable $e) {
                    Log::warning("DetectOverstayVisitorsJob: Failed to revoke expired camera access for visit #{$visit->id}: " . $e->getMessage());
                }
            }

            // Determine target camera device ID for DeviceAlert
            $deviceId = $visit->device_id
                ?? \App\Models\AccessLog::where('visit_id', $visit->id)->latest('captured_at')->value('device_id')
                ?? ($visit->personnel_id ? \App\Models\AccessLog::where('customize_id', $visit->personnel?->customize_id)->latest('captured_at')->value('device_id') : null)
                ?? Device::where('is_active', true)->value('device_id')
                ?? Device::value('device_id');

            $effectiveDeadline = $visit->expires_at ?? $visit->expected_departure;

            if ($deviceId) {
                $visitorName = $visit->visitor ? $visit->visitor->name : "Visitor #{$visit->id}";
                $departureFormatted = $effectiveDeadline ? $effectiveDeadline->format('H:i') : 'N/A';

                $alert = DeviceAlert::create([
                    'device_id' => $deviceId,
                    'alert_type' => 'visitor_overstay',
                    'operator' => 'DetectOverstayVisitorsJob',
                    'severity' => 'WARNING',
                    'title' => "Visitor Overstay: {$visitorName}",
                    'description' => "Visitor {$visitorName} (Badge: {$visit->badge_number}) exceeded pass expiry time of {$departureFormatted}. Temporary camera whitelist revoked.",
                    'details' => [
                        'visit_id' => $visit->id,
                        'visitor_id' => $visit->visitor_id,
                        'visitor_name' => $visitorName,
                        'badge_number' => $visit->badge_number,
                        'expires_at' => $visit->expires_at?->toISOString(),
                        'expected_departure' => $visit->expected_departure?->toISOString(),
                        'host_employee_id' => $visit->host_employee_id,
                    ],
                    'status' => 'NEW',
                    'captured_at' => now(),
                ]);

                try {
                    broadcast(new DeviceAlertReceived($alert));
                } catch (\Throwable $e) {
                    Log::warning("Failed to broadcast DeviceAlertReceived for overstay visit #{$visit->id}: " . $e->getMessage());
                }
            }

            try {
                broadcast(new VisitorSyncUpdated($visit->fresh(['visitor'])));
            } catch (\Throwable $e) {
                Log::warning("Failed to broadcast VisitorSyncUpdated for overstay visit #{$visit->id}: " . $e->getMessage());
            }

            $visitorName = $visit->visitor ? $visit->visitor->name : "Visitor #{$visit->id}";
            $departureFormatted = $effectiveDeadline ? $effectiveDeadline->format('H:i') : 'N/A';

            NotificationService::notifyRoles(
                ['super-admin', 'admin', 'security', 'receptionist'],
                "Visitor Overstay: {$visitorName}",
                "{$visitorName} exceeded pass expiry ({$departureFormatted}). Please verify departure.",
                'warning',
                'visitor',
                '#visitors',
                ['visit_id' => $visit->id, 'visitor_id' => $visit->visitor_id]
            );

            if ($visit->host?->user_id) {
                NotificationService::notifyUser(
                    (int) $visit->host->user_id,
                    "Visitor Overstay Alert: {$visitorName}",
                    "Your visitor {$visitorName} has exceeded their scheduled pass expiry ({$departureFormatted}).",
                    'warning',
                    'visitor',
                    '#visitors',
                    ['visit_id' => $visit->id, 'visitor_id' => $visit->visitor_id]
                );
            }
        }

        VisitorSyncService::invalidateStatsCache();
        Log::info("DetectOverstayVisitorsJob: Flagged {$overstayedVisits->count()} overstayed visits.");
    }
}
