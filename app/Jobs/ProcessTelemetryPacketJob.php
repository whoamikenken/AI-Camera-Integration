<?php

namespace App\Jobs;

use App\Events\AccessLogReceived;
use App\Events\DeviceAlertReceived;
use App\Events\StrangerSnapReceived;
use App\Events\VisitorDetected;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\Personnel;
use App\Models\StrangerSnap;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\ImageStorageService;
use App\Services\NotificationService;
use App\Services\VisitorSyncService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessTelemetryPacketJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(
        public ?string $deviceId,
        public string $operator,
        public array $payload
    ) {
        $this->onQueue('camera-telemetry');
    }

    public function handle(ImageStorageService $storageService): void
    {
        $info = $this->payload['info'] ?? [];

        switch ($this->operator) {
            case 'VerifyPush':
            case 'RecPush':
                $this->processVerifyPush($info, $storageService);
                break;

            case 'StrSnapPush':
            case 'SnapPush':
                if (!empty($info['AlarmAction']) || !empty($this->payload['AlarmAction'])) {
                    $this->processDeviceAlert($this->operator, $info, $storageService);
                } else {
                    $this->processStrangerSnap($info, $storageService);
                }
                break;

            case 'ClothHelmetSnapPush':
            case 'ClothHelmetVerifyPush':
            case 'BehaviorSnapPush':
            case 'FireSmokeSnapPush':
            case 'TemHighSnapPush':
            case 'LeaveSnapPush':
            case 'ParabolicSnapPush':
            case 'VisibleKitchenSnapPush':
            case 'SafetyRidePush':
            case 'ElectricalBicycleSnapPush':
            case 'PlateSnapPush':
            case 'CatAttrSnapPush':
            case 'CountInRegionPush':
            case 'FullStrSnapPush':
                $this->processDeviceAlert($this->operator, $info, $storageService);
                break;

            default:
                if (str_contains($this->operator, 'Alarm') || str_contains($this->operator, 'SnapPush') || !empty($info['AlarmAction']) || !empty($this->payload['AlarmAction'])) {
                    $this->processDeviceAlert($this->operator, $info, $storageService);
                }
                break;
        }
    }

    protected function processVerifyPush(array $info, ImageStorageService $storageService): void
    {
        $personId = isset($info['personId']) ? (int) $info['personId'] : (isset($info['PersonID']) ? (int) $info['PersonID'] : (($this->payload['_source'] ?? null) === 'http' ? 0 : null));
        $timeStr = $info['CreateTime'] ?? $info['StartTime'] ?? $info['SnapTime'] ?? $info['snapTime'] ?? $info['time'] ?? null;

        $rawPic = $this->payload['snap_pic_base64']
            ?? $this->payload['SanpPic']
            ?? $this->payload['SnapPic']
            ?? $this->payload['Pic']
            ?? $this->payload['pic']
            ?? $this->payload['PlatePic']
            ?? $info['SanpPic']
            ?? $info['SnapPic']
            ?? $info['Pic']
            ?? $info['pic']
            ?? null;
        $rawScene = $this->payload['scene_pic_base64']
            ?? $this->payload['ScenePic']
            ?? $this->payload['scene']
            ?? $this->payload['TemPic']
            ?? $info['ScenePic']
            ?? $info['scene']
            ?? null;

        $snapFolder = ($this->payload['_source'] ?? null) === 'http' ? 'verification_snaps' : 'snaps';
        $sceneFolder = ($this->payload['_source'] ?? null) === 'http' ? 'verification_scenes' : 'scenes';

        $snapPicUrl = !empty($rawPic) ? $storageService->storeBase64Image($rawPic, $snapFolder) : null;
        $scenePicUrl = !empty($rawScene) ? $storageService->storeBase64Image($rawScene, $sceneFolder) : null;

        $capturedAt = $this->parseTimestamp($timeStr);

        $customizeId = isset($info['customId']) && is_numeric($info['customId'])
            ? (int) $info['customId']
            : (isset($info['CustomizeID']) && is_numeric($info['CustomizeID']) ? (int) $info['CustomizeID'] : null);

        // Resolve visitor & active visit if this customize_id belongs to a temporary visitor whitelist
        // Perf Task 8.3: Cache customize_id => [personnel_id, visitor_id] and avoid SELECT * (photo_base64)
        $linkedVisit = null;
        $linkedVisitorId = null;
        if ($customizeId) {
            $cacheKey = "telemetry_visitor_lookup:{$customizeId}";
            $cachedLookup = Cache::get($cacheKey);

            if (is_array($cachedLookup)) {
                $cachedVisitorId = $cachedLookup['visitor_id'] ?? null;
                $cachedPersonnelId = $cachedLookup['personnel_id'] ?? null;

                if ($cachedVisitorId !== null) {
                    if ($customizeId >= VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET) {
                        $derivedVisitId = $customizeId - VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET;
                        $linkedVisit = Visit::with(['visitor', 'host'])->find($derivedVisitId);
                    }

                    if (!$linkedVisit && $cachedPersonnelId) {
                        $linkedVisit = Visit::with(['visitor', 'host'])
                            ->where('personnel_id', $cachedPersonnelId)
                            ->latest('id')
                            ->first();
                    }

                    if (!$linkedVisit) {
                        $linkedVisit = Visit::with(['visitor', 'host'])
                            ->where('visitor_id', $cachedVisitorId)
                            ->orderByRaw("CASE WHEN status IN ('checked_in', 'overstayed') THEN 0 WHEN status = 'expected' THEN 1 ELSE 2 END, id DESC")
                            ->first();
                    }

                    $linkedVisitorId = $linkedVisit?->visitor_id ?? (int) $cachedVisitorId;
                }
            } else {
                $personnel = null;

                if ($customizeId >= VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET) {
                    $derivedVisitId = $customizeId - VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET;
                    $linkedVisit = Visit::with(['visitor', 'host'])->find($derivedVisitId);
                }

                if (!$linkedVisit) {
                    $personnel = Personnel::select(['id', 'customize_id', 'name'])
                        ->where('customize_id', $customizeId)
                        ->first();
                    if ($personnel) {
                        $linkedVisit = Visit::with(['visitor', 'host'])
                            ->where('personnel_id', $personnel->id)
                            ->latest('id')
                            ->first();
                    }
                }

                if (!$linkedVisit) {
                    $visitorId = Visitor::where('camera_person_sn', (string) $customizeId)->value('id');
                    if ($visitorId) {
                        $linkedVisitorId = (int) $visitorId;
                        $linkedVisit = Visit::with(['visitor', 'host'])
                            ->where('visitor_id', $linkedVisitorId)
                            ->orderByRaw("CASE WHEN status IN ('checked_in', 'overstayed') THEN 0 WHEN status = 'expected' THEN 1 ELSE 2 END, id DESC")
                            ->first();
                    }
                }

                if ($linkedVisit) {
                    $linkedVisitorId = $linkedVisit->visitor_id;
                }

                if ($linkedVisitorId !== null || $customizeId < VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET) {
                    Cache::put($cacheKey, [
                        'personnel_id' => $personnel?->id ?? $linkedVisit?->personnel_id,
                        'visitor_id' => $linkedVisitorId,
                    ], 300);
                }
            }
        }

        $personName = $info['persionName'] ?? $info['personName'] ?? $info['Name'] ?? $linkedVisit?->visitor?->name;
        if ($personName === null && ($this->payload['_source'] ?? null) === 'http') {
            $personName = 'Unregistered';
        }

        $similarity = null;
        if (isset($info['similarity1'])) {
            $similarity = (float) $info['similarity1'];
        } elseif (isset($info['Similarity1'])) {
            $similarity = (float) $info['Similarity1'];
        } elseif (isset($info['Similarity'])) {
            $similarity = (float) $info['Similarity'];
        }

        $cachedDevice = $this->deviceId ? Device::findCachedByDeviceId($this->deviceId) : null;

        $log = AccessLog::create([
            'device_id' => $this->deviceId,
            'organization_id' => $cachedDevice?->organization_id,
            'visitor_id' => $linkedVisitorId,
            'visit_id' => $linkedVisit?->id,
            'person_id' => $personId,
            'customize_id' => $customizeId,
            'person_uuid' => $info['PersonUUID'] ?? null,
            'person_name' => $personName,
            'verify_status' => (int) ($info['VerifyStatus'] ?? 1),
            'verify_type' => (int) ($info['VerifyType'] ?? $info['VerfyType'] ?? 1),
            'person_type' => (int) ($info['PersonType'] ?? 0),
            'similarity' => $similarity,
            'snap_pic_url' => $snapPicUrl,
            'scene_pic_url' => $scenePicUrl,
            'target_pos' => $info['targetPosInScene'] ?? null,
            'is_no_mask' => (int) ($info['isNoMask'] ?? 0),
            'captured_at' => $capturedAt,
        ]);

        broadcast(new AccessLogReceived($log));

        if ($linkedVisitorId) {
            try {
                broadcast(new VisitorDetected($log->loadMissing('device', 'visitor'), $linkedVisit));
            } catch (\Throwable $e) {
                Log::warning("Failed to broadcast VisitorDetected for log #{$log->id}: " . $e->getMessage());
            }

            if ($log->verify_status === 1 && $linkedVisit) {
                $linkedVisit->loadMissing('visitor', 'host');
                $visitorName = $linkedVisit->visitor?->name ?? $personName ?? "Visitor #{$linkedVisit->id}";
                $device = $this->deviceId ? Device::findCachedByDeviceId($this->deviceId) : null;
                $deviceName = $device?->name ?? $this->deviceId;

                if ($linkedVisit->status === 'expected' && (!$linkedVisit->expected_arrival || $linkedVisit->expected_arrival->isSameDay($capturedAt))) {
                    try {
                        app(VisitorSyncService::class)->checkIn($linkedVisit, [
                            'check_in_time' => $capturedAt,
                        ]);

                        NotificationService::notifyRoles(
                            ['super-admin', 'admin', 'security', 'receptionist'],
                            'Visitor Auto Checked In',
                            "{$visitorName} was automatically checked in at [{$deviceName}].",
                            'info',
                            'visitor',
                            '#visitors',
                            ['visit_id' => $linkedVisit->id, 'visitor_id' => $linkedVisitorId, 'device_id' => $this->deviceId]
                        );
                    } catch (\Throwable $e) {
                        Log::warning("Visitor telemetry auto-check-in failed for visit #{$linkedVisit->id}: " . $e->getMessage());
                    }
                } elseif (in_array($linkedVisit->status, ['checked_in', 'overstayed'], true) && $device?->device_role === 'exit') {
                    $eligibleForExit = !$linkedVisit->check_in_time || $linkedVisit->check_in_time->lte($capturedAt->copy()->subSeconds(60));
                    if ($eligibleForExit) {
                        try {
                            app(VisitorSyncService::class)->checkOut($linkedVisit);

                            NotificationService::notifyRoles(
                                ['super-admin', 'admin', 'security', 'receptionist'],
                                'Visitor Auto Checked Out',
                                "{$visitorName} exited via [{$deviceName}] and was automatically checked out.",
                                'info',
                                'visitor',
                                '#visitors',
                                ['visit_id' => $linkedVisit->id, 'visitor_id' => $linkedVisitorId, 'device_id' => $this->deviceId]
                            );

                            if ($linkedVisit->host?->user_id) {
                                NotificationService::notifyUser(
                                    (int) $linkedVisit->host->user_id,
                                    'Your Visitor Has Departed',
                                    "{$visitorName} exited via [{$deviceName}].",
                                    'info',
                                    'visitor',
                                    '#visitors',
                                    ['visit_id' => $linkedVisit->id, 'visitor_id' => $linkedVisitorId]
                                );
                            }
                        } catch (\Throwable $e) {
                            Log::warning("Visitor telemetry auto-check-out failed for visit #{$linkedVisit->id}: " . $e->getMessage());
                        }
                    }
                }
            } elseif ($log->verify_status === 2) {
                $deviceName = ($this->deviceId ? Device::findCachedByDeviceId($this->deviceId)?->name : null) ?? $this->deviceId;
                $who = $log->person_name ?: ($log->customize_id ? "ID #{$log->customize_id}" : 'Visitor');
                NotificationService::notifyRolesThrottled(
                    "denied:{$this->deviceId}:" . ($log->customize_id ?? $linkedVisitorId),
                    300,
                    ['super-admin', 'admin', 'security'],
                    'Visitor Access Denied',
                    "{$who} was denied access on [{$deviceName}].",
                    'critical',
                    'access',
                    '#logs',
                    ['access_log_id' => $log->id, 'device_id' => $this->deviceId, 'visitor_id' => $linkedVisitorId]
                );
            }
        } elseif ($log->verify_status === 1) {
            \App\Jobs\ProcessAttendancePunchJob::dispatch($log);
        } elseif ($log->verify_status === 2) {
            $deviceName = ($this->deviceId ? Device::findCachedByDeviceId($this->deviceId)?->name : null) ?? $this->deviceId;
            $who = $log->person_name ?: ($log->customize_id ? "ID #{$log->customize_id}" : 'Unknown person');
            NotificationService::notifyRolesThrottled(
                "denied:{$this->deviceId}:" . ($log->customize_id ?? $who),
                300,
                ['super-admin', 'admin', 'security'],
                'Access Denied / Blacklisted Match',
                "{$who} was denied access on [{$deviceName}].",
                'critical',
                'access',
                '#logs',
                ['access_log_id' => $log->id, 'device_id' => $this->deviceId]
            );
        }
    }

    protected function processStrangerSnap(array $info, ImageStorageService $storageService): void
    {
        $snapId = isset($info['SnapID']) ? (int) $info['SnapID'] : null;
        $timeStr = $info['CreateTime'] ?? $info['StartTime'] ?? $info['SnapTime'] ?? $info['snapTime'] ?? $info['time'] ?? null;

        $rawPic = $this->payload['snap_pic_base64']
            ?? $this->payload['SanpPic']
            ?? $this->payload['SnapPic']
            ?? $this->payload['Pic']
            ?? $this->payload['pic']
            ?? $this->payload['PlatePic']
            ?? $info['SanpPic']
            ?? $info['SnapPic']
            ?? $info['Pic']
            ?? $info['pic']
            ?? null;
        $rawScene = $this->payload['scene_pic_base64']
            ?? $this->payload['ScenePic']
            ?? $this->payload['scene']
            ?? $this->payload['TemPic']
            ?? $info['ScenePic']
            ?? $info['scene']
            ?? null;

        $snapFolder = ($this->payload['_source'] ?? null) === 'http' ? 'stranger_snaps' : 'strangers';
        $sceneFolder = ($this->payload['_source'] ?? null) === 'http' ? 'stranger_scenes' : 'scenes';

        $snapPicUrl = !empty($rawPic) ? $storageService->storeBase64Image($rawPic, $snapFolder) : null;
        $scenePicUrl = !empty($rawScene) ? $storageService->storeBase64Image($rawScene, $sceneFolder) : null;

        $capturedAt = $this->parseTimestamp($timeStr);

        $cachedDevice = $this->deviceId ? Device::findCachedByDeviceId($this->deviceId) : null;

        $snap = StrangerSnap::create([
            'device_id' => $this->deviceId,
            'organization_id' => $cachedDevice?->organization_id,
            'snap_id' => $snapId,
            'snap_pic_url' => $snapPicUrl ?: '',
            'scene_pic_url' => $scenePicUrl,
            'target_pos' => $info['targetPosInScene'] ?? null,
            'is_no_mask' => (int) ($info['isNoMask'] ?? 0),
            'alarm_action' => null,
            'captured_at' => $capturedAt,
        ]);

        broadcast(new StrangerSnapReceived($snap));

        $deviceName = ($this->deviceId ? Device::findCachedByDeviceId($this->deviceId)?->name : null) ?? $this->deviceId;
        NotificationService::notifyRolesThrottled(
            "stranger_snap:{$this->deviceId}",
            30,
            ['super-admin', 'admin', 'security'],
            'Stranger Detected',
            "Unregistered person captured by [{$deviceName}].",
            'warning',
            'stranger',
            '#strangers',
            [
                'device_id' => $this->deviceId,
                'snap_id' => $snap->id,
                'snap_pic_url' => $snapPicUrl,
            ]
        );
    }

    protected function processDeviceAlert(string $operator, array $info, ImageStorageService $storageService): void
    {
        $rawPic = $this->payload['snap_pic_base64']
            ?? $this->payload['SanpPic']
            ?? $this->payload['SnapPic']
            ?? $this->payload['Pic']
            ?? $this->payload['pic']
            ?? $this->payload['PlatePic']
            ?? $info['SanpPic']
            ?? $info['SnapPic']
            ?? $info['Pic']
            ?? $info['pic']
            ?? null;
        $rawScene = $this->payload['scene_pic_base64']
            ?? $this->payload['ScenePic']
            ?? $this->payload['scene']
            ?? $this->payload['TemPic']
            ?? $info['ScenePic']
            ?? $info['scene']
            ?? null;

        $snapPicUrl = !empty($rawPic) ? $storageService->storeBase64Image($rawPic, 'alerts') : null;
        $scenePicUrl = !empty($rawScene) ? $storageService->storeBase64Image($rawScene, 'alerts') : null;

        $timeStr = $info['time'] ?? $info['SnapTime'] ?? $info['snapTime'] ?? $info['CreateTime'] ?? $info['StartTime'] ?? $info['startTime'] ?? null;
        $capturedAt = $this->parseTimestamp($timeStr);

        $alertType = 'GENERIC_ALARM';
        $severity = 'WARNING';
        $title = 'Edge Security Alert';
        $description = $info['AlarmAction'] ?? $this->payload['AlarmAction'] ?? null;

        switch ($operator) {
            case 'ClothHelmetSnapPush':
            case 'ClothHelmetVerifyPush':
                $alertType = 'PPE_VIOLATION';
                $severity = 'WARNING';
                $helmet = (int) ($info['helmet'] ?? $info['Helmet'] ?? 0);
                $vest = (int) ($info['reflectiveVest'] ?? $info['ReflectiveVest'] ?? 0);
                if ($helmet === 1 && $vest === 1) {
                    $title = 'Missing Hardhat & Safety Vest';
                    $description = 'Worker detected without protective helmet and high-visibility vest.';
                } elseif ($helmet === 1) {
                    $title = 'Missing Protective Hardhat';
                    $description = 'Worker detected in designated zone without safety helmet.';
                } elseif ($vest === 1) {
                    $title = 'Missing High-Visibility Vest';
                    $description = 'Worker detected in zone without required reflective vest.';
                } else {
                    $title = 'PPE Safety Compliance Alert';
                }
                break;

            case 'BehaviorSnapPush':
                $bType = (int) ($info['behaviourType'] ?? $info['BehaviorType'] ?? 0);
                $alertType = $bType === 0 ? 'TRIPWIRE_INCURSION' : 'AREA_INTRUSION';
                $severity = 'CRITICAL';
                $title = $bType === 0 ? 'Perimeter Tripwire Incursion' : 'Restricted Area Intrusion';
                $dir = (int) ($info['behaviourDirection'] ?? $info['BehaviorDirection'] ?? 0);
                $dirLabels = ['Left to Right', 'Right to Left', 'Zone Entry', 'Zone Exit'];
                $description = "Intrusion detected. Direction: " . ($dirLabels[$dir] ?? 'Unknown');
                break;

            case 'FireSmokeSnapPush':
                $alertType = 'FIRE_SMOKE';
                $severity = 'CRITICAL';
                $fire = (int) ($info['fire'] ?? $info['Fire'] ?? 0);
                $smoke = (int) ($info['smoke'] ?? $info['Smoke'] ?? 0);
                $title = $fire === 1 ? 'Open Flame / Fire Detected!' : 'Smoke Plume Detected!';
                $description = 'Immediate emergency investigation required at camera coverage zone.';
                break;

            case 'TemHighSnapPush':
                $alertType = 'TEMPERATURE_HIGH';
                $severity = 'CRITICAL';
                $spark = (int) ($info['sparkAlarm'] ?? $info['SparkAlarm'] ?? 0);
                $title = $spark > 0 ? 'Electrical Spark / Arc Flash Detected' : 'Extreme Temperature Rise Alert';
                $description = 'Thermal sensor threshold exceeded. Inspect electrical and heat sources.';
                break;

            case 'LeaveSnapPush':
                $alertType = 'LEAVE_POST';
                $severity = 'WARNING';
                $title = 'Duty Post Unattended / Guard Absence';
                $description = 'Assigned monitoring post or workstation has been left vacant.';
                break;

            case 'ParabolicSnapPush':
                $alertType = 'PARABOLIC_DROP';
                $severity = 'CRITICAL';
                $title = 'Object Dropped from Height';
                $description = 'Falling object detected from building facade.';
                break;

            case 'VisibleKitchenSnapPush':
                $alertType = 'KITCHEN_HYGIENE';
                $severity = 'WARNING';
                $title = 'Kitchen Hygiene Infraction';
                $description = 'Sanitary rule infraction detected in food preparation zone.';
                break;

            case 'SafetyRidePush':
            case 'ElectricalBicycleSnapPush':
                $alertType = 'SAFETY_RIDE';
                $severity = 'INFO';
                $title = 'E-Bike Helmet Violation';
                $description = 'Electric bicycle rider detected without safety helmet.';
                break;

            case 'PlateSnapPush':
            case 'CatAttrSnapPush':
            case 'FullStrSnapPush':
                $alertType = $operator === 'FullStrSnapPush' ? 'STRUCTURED_CAPTURE' : 'PLATE_RECOGNITION';
                $severity = 'INFO';
                $plate = $info['LicencePlate'] ?? $info['carplate'] ?? ($info['ObjectAttr']['Carplate'] ?? null) ?? 'Unknown';
                $title = $operator === 'FullStrSnapPush'
                    ? ($plate !== 'Unknown' ? "Vehicle Capture: {$plate}" : 'Personnel & Vehicular Capture')
                    : "Vehicle Plate: {$plate}";
                $description = $plate !== 'Unknown' ? "Vehicle detected with plate {$plate}" : 'Structured target captured.';
                break;

            case 'CountInRegionPush':
                $alertType = 'OVERCROWDING';
                $severity = 'WARNING';
                $count = $info['realtimeCount'] ?? 0;
                $title = "Zone Density Threshold Exceeded ({$count} People)";
                $description = "High occupancy detected in monitored sector.";
                break;

            default:
                if (!empty($info['AlarmAction'])) {
                    $alertType = 'AI_RULE_VIOLATION';
                    $title = $info['AlarmAction'];
                }
                break;
        }

        $alert = DeviceAlert::create([
            'device_id' => $this->deviceId,
            'alert_type' => $alertType,
            'operator' => $operator,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'snap_pic_url' => $snapPicUrl,
            'scene_pic_url' => $scenePicUrl,
            'details' => $info,
            'status' => 'NEW',
            'captured_at' => $capturedAt,
        ]);

        broadcast(new DeviceAlertReceived($alert));

        $device = $this->deviceId ? Device::findCachedByDeviceId($this->deviceId) : null;
        $deviceName = $device?->name ?? $this->deviceId;
        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'security'],
            $title,
            "Camera [{$deviceName}] reported {$title}." . ($description ? " {$description}" : ''),
            $severity === 'CRITICAL' ? 'critical' : ($severity === 'WARNING' ? 'warning' : 'info'),
            'alert',
            '#alerts',
            [
                'alert_id' => $alert->id,
                'device_id' => $this->deviceId,
                'alert_type' => $alertType,
                'snap_pic_url' => $snapPicUrl,
            ]
        );
    }

    protected function parseTimestamp(?string $timeStr): Carbon
    {
        if (empty($timeStr)) {
            return now();
        }

        try {
            return Carbon::parse($timeStr);
        } catch (\Throwable $e) {
            return now();
        }
    }
}
