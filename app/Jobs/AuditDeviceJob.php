<?php

namespace App\Jobs;

use App\Events\DeviceAuditCompleted;
use App\Models\Device;
use App\Services\CameraService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AuditDeviceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(
        public Device $device,
        public ?int $userId = null,
        public ?string $taskToken = null
    ) {
        $this->onQueue('camera-sync');
    }

    public function handle(CameraService $cameraService): array
    {
        $device = $this->device;

        if ($this->taskToken) {
            Cache::put("device_audit_task:{$this->taskToken}", [
                'status' => 'PROCESSING',
                'device_id' => $device->device_id,
                'task_token' => $this->taskToken,
                'started_at' => now()->toIso8601String(),
            ], 3600);
        }

        try {
            $listResult = ['success' => true, 'data' => []];
            $infoResult = ['success' => true, 'data' => []];
            $personNumResult = ['success' => true, 'data' => []];
            $mqttResult = ['success' => true, 'data' => []];
            $countResult = ['success' => true, 'data' => []];

            $cameraPersons = [];
            $compiledListInfo = [];

            try {
                $beginNo = 0;
                $pageSize = 100;
                $maxPages = 50;

                for ($page = 0; $page < $maxPages; $page++) {
                    $pageRes = $cameraService->searchPersonList($device, $beginNo, $pageSize);
                    if ($page === 0) {
                        $listResult = $pageRes;
                    }
                    if (empty($pageRes['success'])) {
                        break;
                    }

                    $pageData = $pageRes['data'] ?? [];
                    $pageInfo = $pageData['info'] ?? $pageData;
                    $pageCount = 0;
                    $addedThisPage = 0;

                    if (is_array($pageInfo)) {
                        foreach ($pageInfo as $key => $val) {
                            if (is_array($val)) {
                                if (str_starts_with((string) $key, 'Personinfo_') || isset($val['CustomizeID']) || isset($val['customId']) || isset($val['id'])) {
                                    $pageCount++;
                                    $cId = (int) ($val['CustomizeID'] ?? $val['customId'] ?? $val['id'] ?? 0);
                                    if ($cId > 0 && !isset($cameraPersons[$cId])) {
                                        $cameraPersons[$cId] = [
                                            'customize_id' => $cId,
                                            'name' => $val['Name'] ?? $val['name'] ?? "Person {$cId}",
                                            'person_type' => (int) ($val['PersonType'] ?? $val['personType'] ?? 0),
                                            'gender' => (int) ($val['Gender'] ?? $val['gender'] ?? 0),
                                            'id_card' => $val['IDCard'] ?? $val['id_card'] ?? $val['idCard'] ?? null,
                                            'tel_num' => $val['TelNum'] ?? $val['tel_num'] ?? $val['telnum1'] ?? null,
                                        ];
                                        $compiledListInfo['Personinfo_' . count($compiledListInfo)] = $val;
                                        $addedThisPage++;
                                    }
                                } elseif ($key === 'PersonList' || $key === 'persons' || $key === 'list') {
                                    foreach ($val as $p) {
                                        if (is_array($p)) {
                                            $pageCount++;
                                            $cId = (int) ($p['CustomizeID'] ?? $p['customId'] ?? $p['id'] ?? 0);
                                            if ($cId > 0 && !isset($cameraPersons[$cId])) {
                                                $cameraPersons[$cId] = [
                                                    'customize_id' => $cId,
                                                    'name' => $p['Name'] ?? $p['name'] ?? "Person {$cId}",
                                                    'person_type' => (int) ($p['PersonType'] ?? $p['personType'] ?? 0),
                                                    'gender' => (int) ($p['Gender'] ?? $p['gender'] ?? 0),
                                                    'id_card' => $p['IDCard'] ?? $p['id_card'] ?? $p['idCard'] ?? null,
                                                    'tel_num' => $p['TelNum'] ?? $p['tel_num'] ?? $p['telnum1'] ?? null,
                                                ];
                                                $compiledListInfo['Personinfo_' . count($compiledListInfo)] = $p;
                                                $addedThisPage++;
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }

                    $totalExpected = (int) ($pageInfo['totalPersonNum'] ?? $pageInfo['TotalNum'] ?? $pageInfo['PersonNum'] ?? 0);
                    if ($pageCount < $pageSize || $addedThisPage === 0 || ($totalExpected > 0 && count($cameraPersons) >= $totalExpected)) {
                        break;
                    }

                    $beginNo += $pageSize;
                }
            } catch (\Throwable $e) {
                $listResult = ['success' => false, 'data' => []];
            }

            // getSysParam() aliases getDeviceInformation(), and getSubscribe() aliases getMqttParam() — query each once
            try {
                $infoResult = $cameraService->getDeviceInformation($device);
            } catch (\Throwable $e) {
                $infoResult = ['success' => false, 'data' => []];
            }

            try {
                $personNumResult = $cameraService->searchPersonNum($device);
            } catch (\Throwable $e) {
                $personNumResult = ['success' => false, 'data' => []];
            }

            try {
                $mqttResult = $cameraService->getMqttParam($device);
            } catch (\Throwable $e) {
                $mqttResult = ['success' => false, 'data' => []];
            }

            try {
                $countResult = $cameraService->getCount($device);
            } catch (\Throwable $e) {
                $countResult = ['success' => false, 'data' => []];
            }

            $listData = $listResult['data'] ?? [];
            $info = $listData['info'] ?? $listData;
            if (!empty($compiledListInfo)) {
                $listData = [
                    'operator' => $listData['operator'] ?? 'SearchPersonList-Ack',
                    'code' => $listData['code'] ?? 200,
                    'info' => array_merge(is_array($info) ? $info : [], $compiledListInfo),
                ];
            }

            $hasAuthoritativeEdgeList = !empty($listResult['success'])
                && (($info['verified_by'] ?? null) !== 'heartbeat')
                && (isset($info['PersonNum']) || isset($info['totalPersonNum']) || !empty($cameraPersons));

            if ($hasAuthoritativeEdgeList) {
                Cache::put("camera_face_list:{$device->device_id}", $listData, 300);
                Cache::put("camera_edge_roster:{$device->device_id}", array_map('strval', array_keys($cameraPersons)), 300);
            }

            $hardwareSnapshot = [
                'has_authoritative_edge_list' => $hasAuthoritativeEdgeList,
                'camera_persons' => $cameraPersons,
                'device_info_raw' => $infoResult['data'] ?? null,
                'mqtt_config_raw' => $mqttResult['data'] ?? null,
                'realtime_hardware' => [
                    'sys_param' => $infoResult['data']['info'] ?? null,
                    'device_info' => $infoResult['data']['info'] ?? null,
                    'mqtt_param' => $mqttResult['data']['info'] ?? null,
                    'subscribe_info' => $mqttResult['data']['info'] ?? null,
                    'flow_count' => $countResult['data']['info'] ?? null,
                    'person_num' => $personNumResult['data']['info'] ?? null,
                ],
                'personnel_count' => $personNumResult['data']['info']['PersonNum'] ?? null,
                'audited_at' => now()->toIso8601String(),
            ];

            Cache::put("camera_audit_hardware:{$device->device_id}", $hardwareSnapshot, 300);

            $summary = [
                'total_on_camera' => count($cameraPersons),
                'has_authoritative_edge_list' => $hasAuthoritativeEdgeList,
                'audited_at' => $hardwareSnapshot['audited_at'],
            ];

            if ($this->taskToken) {
                Cache::put("device_audit_task:{$this->taskToken}", [
                    'status' => 'COMPLETED',
                    'device_id' => $device->device_id,
                    'task_token' => $this->taskToken,
                    'summary' => $summary,
                    'completed_at' => now()->toIso8601String(),
                ], 3600);
            }

            try {
                broadcast(new DeviceAuditCompleted(
                    $device->device_id,
                    $this->taskToken,
                    'completed',
                    $summary,
                    null
                ));
            } catch (\Throwable $broadcastErr) {
                Log::warning("AuditDeviceJob broadcast warning for device {$device->device_id}: " . $broadcastErr->getMessage());
            }

            return $hardwareSnapshot;
        } catch (\Throwable $e) {
            if ($this->taskToken) {
                Cache::put("device_audit_task:{$this->taskToken}", [
                    'status' => 'FAILED',
                    'device_id' => $device->device_id,
                    'task_token' => $this->taskToken,
                    'error' => $e->getMessage(),
                    'completed_at' => now()->toIso8601String(),
                ], 3600);
            }

            try {
                broadcast(new DeviceAuditCompleted(
                    $device->device_id,
                    $this->taskToken,
                    'failed',
                    null,
                    $e->getMessage()
                ));
            } catch (\Throwable) {
                // Ignore secondary broadcast errors
            }

            Log::error("AuditDeviceJob failed for device {$device->device_id}: " . $e->getMessage());

            throw $e;
        }
    }
}
