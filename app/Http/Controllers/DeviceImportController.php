<?php

namespace App\Http\Controllers;

use App\Jobs\AuditDeviceJob;
use App\Jobs\ImportCameraPersonnelJob;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Personnel;
use App\Models\SyncTask;
use App\Services\CameraService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DeviceImportController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(protected CameraService $cameraService)
    {
    }

    public function importPersonnel(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        if ($request->boolean('sync') || (config('camera.sync_import_in_request', false) && ! $request->has('async') && ! $request->hasHeader('Prefer'))) {
            $result = $this->cameraService->importPersonnelFromCamera($device);

            return response()->json($result);
        }

        $taskToken = (string) Str::uuid();
        Cache::put("import_task:{$taskToken}", [
            'status' => 'QUEUED',
            'device_id' => $device->device_id,
            'task_token' => $taskToken,
            'queued_at' => now()->toIso8601String(),
        ], 3600);

        ImportCameraPersonnelJob::dispatch($device, auth()->id(), $taskToken);

        return response()->json([
            'success' => true,
            'status' => 'QUEUED',
            'message' => 'Personnel import task dispatched successfully.',
            'device_id' => $device->device_id,
            'task_token' => $taskToken,
        ], 202);
    }

    public function importPersonnelStatus(Request $request, Device $device, string $taskToken): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        $cached = Cache::get("import_task:{$taskToken}");
        if (! is_array($cached) || ($cached['device_id'] ?? null) !== $device->device_id) {
            return response()->json([
                'success' => false,
                'message' => 'Import task not found or expired.',
            ], 404);
        }

        return response()->json(array_merge([
            'success' => true,
        ], $cached));
    }

    public function audit(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'audit', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        $isFresh = $request->boolean('fresh') || $request->boolean('force');
        $taskToken = null;
        $refreshQueued = false;
        $auditStatus = 'CACHED';

        // Perf Task 8.10: Offload multi-page synchronous MQTT polling (up to 54 calls) to async AuditDeviceJob.
        // Under async Redis queues, returns cached state + QUEUED status immediately (202);
        // under QUEUE_CONNECTION=sync (or after worker completion), reads the freshly cached hardware snapshot.
        if ($isFresh) {
            $taskToken = (string) Str::uuid();
            Cache::put("device_audit_task:{$taskToken}", [
                'status' => 'QUEUED',
                'device_id' => $device->device_id,
                'task_token' => $taskToken,
                'queued_at' => now()->toIso8601String(),
            ], 3600);

            AuditDeviceJob::dispatch($device, auth()->id(), $taskToken);

            $taskState = Cache::get("device_audit_task:{$taskToken}");
            $auditStatus = is_array($taskState) ? (string) ($taskState['status'] ?? 'QUEUED') : 'QUEUED';
            $refreshQueued = in_array($auditStatus, ['QUEUED', 'PROCESSING'], true);
        }

        $hardwareSnapshot = Cache::get("camera_audit_hardware:{$device->device_id}");
        $hasSnapshot = is_array($hardwareSnapshot);

        $hasAuthoritativeEdgeList = $isFresh
            && ! $refreshQueued
            && $hasSnapshot
            && ! empty($hardwareSnapshot['has_authoritative_edge_list']);

        $cameraPersons = [];
        if ($hasSnapshot && is_array($hardwareSnapshot['camera_persons'] ?? null)) {
            foreach ($hardwareSnapshot['camera_persons'] as $cId => $cp) {
                $intCid = (int) $cId;
                if ($intCid > 0 && is_array($cp)) {
                    $cameraPersons[$intCid] = $cp;
                }
            }
        }

        if (empty($cameraPersons) && ! $hasAuthoritativeEdgeList) {
            $cachedFaceList = Cache::get("camera_face_list:{$device->device_id}");
            $cachedEdgeRoster = Cache::get("camera_edge_roster:{$device->device_id}");

            if ($cachedFaceList && isset($cachedFaceList['info']) && is_array($cachedFaceList['info'])) {
                foreach ($cachedFaceList['info'] as $key => $val) {
                    if (is_array($val) && (str_starts_with((string) $key, 'Personinfo_') || isset($val['CustomizeID']) || isset($val['customId']))) {
                        $cId = (int) ($val['CustomizeID'] ?? $val['customId'] ?? 0);
                        if ($cId > 0) {
                            $cameraPersons[$cId] = [
                                'customize_id' => $cId,
                                'name' => $val['Name'] ?? $val['name'] ?? "Person {$cId}",
                                'person_type' => (int) ($val['PersonType'] ?? $val['personType'] ?? 0),
                                'gender' => (int) ($val['Gender'] ?? $val['gender'] ?? 0),
                                'id_card' => $val['IDCard'] ?? $val['id_card'] ?? null,
                                'tel_num' => $val['TelNum'] ?? $val['telnum1'] ?? null,
                            ];
                        }
                    }
                }
            } elseif ($cachedEdgeRoster && is_array($cachedEdgeRoster)) {
                foreach ($cachedEdgeRoster as $cIdStr) {
                    $cId = (int) $cIdStr;
                    if ($cId > 0 && ! isset($cameraPersons[$cId])) {
                        $cameraPersons[$cId] = [
                            'customize_id' => $cId,
                            'name' => "Person {$cId}",
                            'person_type' => 0,
                            'gender' => 0,
                            'id_card' => null,
                            'tel_num' => null,
                        ];
                    }
                }
            }
        }

        $localPersonnel = Personnel::select(['id', 'customize_id', 'name', 'person_type', 'gender', 'id_card', 'tel_num', 'photo_path'])
            ->orderBy('customize_id', 'asc')
            ->get();
        $localPersonnelKeyed = $localPersonnel->keyBy('customize_id');

        $latestTaskIds = SyncTask::where('device_id', $device->device_id)
            ->whereNotNull('personnel_id')
            ->groupBy('personnel_id')
            ->selectRaw('MAX(id)');
        $syncTasks = SyncTask::whereIn('id', $latestTaskIds)
            ->get()
            ->keyBy('personnel_id');

        $auditList = [];
        $syncedCount = 0;
        $missingCount = 0;
        $pendingCount = 0;

        foreach ($localPersonnel as $local) {
            $cId = (int) $local->customize_id;
            $foundOnEdge = isset($cameraPersons[$cId]);
            $syncTask = $syncTasks->get($local->id);
            $taskStatus = $syncTask?->status;

            if ($foundOnEdge) {
                $status = 'SYNCED';
                $statusLabel = 'Verified on Camera';
                $syncedCount++;
            } elseif (! $hasAuthoritativeEdgeList && $taskStatus === 'COMPLETED') {
                $status = 'SYNCED';
                $statusLabel = 'Synced (Outbox Confirmed)';
                $syncedCount++;
            } elseif ($taskStatus === 'PENDING' || $taskStatus === 'PROCESSING') {
                $status = 'PENDING';
                $statusLabel = 'Sync Pending';
                $pendingCount++;
            } else {
                $status = 'MISSING';
                $statusLabel = 'Missing on Camera';
                $missingCount++;
            }

            $auditList[] = [
                'id' => $local->id,
                'customize_id' => $local->customize_id,
                'name' => $local->name,
                'person_type' => (int) $local->person_type,
                'gender' => (int) $local->gender,
                'id_card' => $local->id_card,
                'tel_num' => $local->tel_num,
                'photo_url' => $local->photo_url,
                'on_camera' => $foundOnEdge,
                'sync_task_status' => $taskStatus,
                'status' => $status,
                'status_label' => $statusLabel,
                'last_synced_at' => $syncTask?->updated_at?->toIso8601String(),
            ];
        }

        // Also append any untracked persons returned from the camera hardware that don't exist in local personnel
        foreach ($cameraPersons as $cId => $cp) {
            $existsInLocal = $localPersonnelKeyed->has($cId);
            if (! $existsInLocal) {
                $auditList[] = [
                    'id' => null,
                    'customize_id' => $cId,
                    'name' => $cp['name'],
                    'person_type' => (int) $cp['person_type'],
                    'gender' => (int) ($cp['gender'] ?? 0),
                    'id_card' => $cp['id_card'] ?? null,
                    'tel_num' => $cp['tel_num'] ?? null,
                    'photo_url' => null,
                    'on_camera' => true,
                    'sync_task_status' => null,
                    'status' => 'UNTRACKED',
                    'status_label' => 'Untracked on Camera',
                    'last_synced_at' => null,
                ];
                $syncedCount++;
            }
        }

        $counts = Cache::remember("device_counts:{$device->device_id}", 30, function () use ($device) {
            return [
                'access_logs_count' => $device->accessLogs()->count(),
                'stranger_snaps_count' => $device->strangerSnaps()->count(),
            ];
        });

        $recentLogs = AccessLog::where('device_id', $device->device_id)
            ->orderBy('captured_at', 'desc')
            ->take(20)
            ->get();

        $realtimeHardware = $hasSnapshot && is_array($hardwareSnapshot['realtime_hardware'] ?? null)
            ? $hardwareSnapshot['realtime_hardware']
            : [
                'sys_param' => null,
                'device_info' => null,
                'mqtt_param' => null,
                'subscribe_info' => null,
                'flow_count' => null,
                'person_num' => null,
            ];

        $httpStatus = $refreshQueued ? 202 : 200;

        return response()->json([
            'success' => true,
            'code' => $httpStatus,
            'audit_status' => $auditStatus,
            'refresh_queued' => $refreshQueued,
            'task_token' => $taskToken,
            'audited_at' => $hasSnapshot ? ($hardwareSnapshot['audited_at'] ?? null) : null,
            'device' => array_merge($device->toArray(), [
                'endpoint_url' => $device->endpoint_url,
                'is_online' => $device->is_online,
                'access_logs_count' => $counts['access_logs_count'],
                'stranger_snaps_count' => $counts['stranger_snaps_count'],
            ]),
            'audit' => [
                'transport' => $device->isWanReversePoll() ? 'WAN HTTP Reverse Polling v1.01' : 'Pure WAN MQTT Architecture',
                'mqtt_topic' => $device->mqtt_topic ?: "mqtt/face/{$device->device_id}",
                'is_online' => $device->is_online,
                'device_info' => $hasSnapshot ? ($hardwareSnapshot['device_info_raw'] ?? null) : null,
                'mqtt_config' => $hasSnapshot ? ($hardwareSnapshot['mqtt_config_raw'] ?? null) : null,
                'personnel_count' => ($hasSnapshot ? ($hardwareSnapshot['personnel_count'] ?? null) : null) ?? (count($cameraPersons) ?: $localPersonnel->count()),
            ],
            'recent_logs' => $recentLogs,
            'realtime_hardware' => $realtimeHardware,
            'face_audit' => [
                'total_in_db' => $localPersonnel->count(),
                'total_on_camera' => count($cameraPersons) ?: $syncedCount,
                'synced_count' => $syncedCount,
                'missing_on_camera_count' => $missingCount,
                'pending_count' => $pendingCount,
                'in_sync' => $missingCount === 0 && $pendingCount === 0,
                'user_roster' => $auditList,
                'camera_list' => $auditList,
                'camera_personnel' => array_values($cameraPersons),
                'missing_on_camera' => array_values(array_filter($auditList, fn ($p) => $p['status'] === 'MISSING' || $p['status'] === 'PENDING')),
            ],
        ], $httpStatus);
    }

    protected function authorizeDeviceAction(Request $request, string $ability, Device $device): bool
    {
        $user = $request->user();
        if (! $user) {
            return $this->canAccessTenantOrg($request, $device->organization_id, true);
        }

        return Gate::forUser($user)->allows($ability, $device);
    }
}
