<?php

namespace App\Jobs;

use App\Models\BulkCampaign;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Personnel;
use App\Models\SyncTask;
use App\Services\AccessControlService;
use App\Services\CameraMqttService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BulkPersonnelSyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(
        public array $personnelIds = [],
        public ?int $campaignId = null,
        public string $action = 'sync', // 'sync' or 'delete'
        public ?int $targetDeviceId = null
    ) {
        $this->onQueue('camera-sync');
    }

    public function handle(CameraMqttService $cameraService, ?AccessControlService $accessControlService = null): void
    {
        $accessControlService = $accessControlService ?? app(AccessControlService::class);
        $campaign = $this->campaignId ? BulkCampaign::find($this->campaignId) : null;

        if ($campaign) {
            $campaign->markProcessing();
        }

        if (empty($this->personnelIds)) {
            if ($campaign) {
                $campaign->markCompleted('completed');
            }
            return;
        }

        if ($this->action === 'delete') {
            $this->handleBulkDelete($cameraService, $accessControlService, $campaign);
        } else {
            $this->handleBulkSync($cameraService, $accessControlService, $campaign);
        }
    }

    protected function handleBulkSync(CameraMqttService $cameraService, AccessControlService $accessControlService, ?BulkCampaign $campaign): void
    {
        $personnelRecords = Personnel::whereIn('id', $this->personnelIds)->get();

        // Perf Task 7.3: Batch-resolve target devices for all personnel in O(1) SQL queries
        $deviceToPersonnelMap = [];
        $activeDevices = collect();

        if ($this->targetDeviceId) {
            $targetDevice = Device::where('id', $this->targetDeviceId)->where('is_active', true)->first();
            if ($targetDevice) {
                $activeDevices->put($targetDevice->id, $targetDevice);
                $deviceToPersonnelMap[$targetDevice->id] = $personnelRecords->all();
            }
        } else {
            $batch = $accessControlService->resolveAuthorizedDevicesBatch($personnelRecords);
            $activeDevices = $batch['devices'];
            $personnelMap = $personnelRecords->keyBy('id');

            foreach ($batch['personnel_device_map'] as $personId => $deviceIds) {
                $person = $personnelMap->get($personId);
                if (!$person) {
                    continue;
                }
                foreach ($deviceIds as $devId) {
                    $deviceToPersonnelMap[$devId][] = $person;
                }
            }
        }

        $processedIds = [];
        $failedIds = [];

        // 2. For each device, chunk personnel into packets (500 for WAN reverse poll, 50 for MQTT)
        foreach ($deviceToPersonnelMap as $deviceId => $persons) {
            $device = $activeDevices->get($deviceId) ?? Device::find($deviceId);
            if (!$device || !$device->is_active) {
                continue;
            }

            if ($device->isWanReversePoll()) {
                $chunks = array_chunk($persons, 500);
                foreach ($chunks as $chunk) {
                    $operatorInfo = [
                        'Total' => count($chunk),
                        'DeviceID' => (string) $device->device_id,
                        'operator' => 'AddPersons',
                    ];
                    $messageId = 'WAN-' . strtoupper(Str::random(10));
                    $now = now();
                    $syncTaskRows = [];
                    $chunkPersonnelIds = [];
                    $customizeIds = [];

                    foreach (array_values($chunk) as $idx => $person) {
                        $operatorInfo["Personinfo_{$idx}"] = SyncDevicePersonnelJob::formatWanPersonInfo($person, $cameraService);
                        $syncTaskRows[] = [
                            'device_id' => $device->device_id,
                            'personnel_id' => $person->id,
                            'action' => 'ADD',
                            'status' => 'PROCESSING',
                            'attempts' => 1,
                            'error_message' => null,
                            'payload' => json_encode([
                                'person_name' => $person->name,
                                'customize_id' => $person->customize_id,
                                'batch_id' => $messageId,
                            ]),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        $chunkPersonnelIds[] = $person->id;
                        $customizeIds[] = (int) $person->customize_id;
                        $processedIds[$person->id] = true;
                    }

                    DB::transaction(function () use ($device, $operatorInfo, $syncTaskRows, $chunkPersonnelIds, $customizeIds, $messageId) {
                        $beforeMaxId = (int) SyncTask::where('device_id', $device->device_id)->max('id');

                        // Perf Task 8.11: Batch-insert SyncTask rows (100/chunk keeps bindings safely below SQLite 999 limit)
                        foreach (array_chunk($syncTaskRows, 100) as $insertChunk) {
                            SyncTask::insert($insertChunk);
                        }

                        $syncTaskIds = SyncTask::select(['id', 'payload'])
                            ->where('device_id', $device->device_id)
                            ->where('id', '>', $beforeMaxId)
                            ->whereIn('personnel_id', $chunkPersonnelIds)
                            ->orderBy('id')
                            ->get()
                            ->filter(fn (SyncTask $t) => ($t->payload['batch_id'] ?? null) === $messageId)
                            ->pluck('id')
                            ->map(fn ($id) => (int) $id)
                            ->values()
                            ->all();

                        $nextTaskId = DeviceCommand::nextTaskId();
                        DeviceCommand::create([
                            'device_id' => $device->id,
                            'message_id' => $messageId,
                            'task_id' => $nextTaskId,
                            'operator' => 'AddPersons',
                            'transport' => 'wan_reverse_poll',
                            'status' => 'pending',
                            'payload' => [
                                'OperatorInfo' => $operatorInfo,
                                'sync_task_ids' => $syncTaskIds,
                                'customize_ids' => $customizeIds,
                            ],
                            'dispatched_at' => now(),
                        ]);
                    });
                }
                continue;
            }

            $chunks = array_chunk($persons, 50);

            foreach ($chunks as $chunk) {
                $payloadItems = [];
                foreach ($chunk as $person) {
                    $payloadItems[] = $cameraService->buildPersonnelInfo($person, true);
                }

                try {
                    $res = $cameraService->addPersons($device, $payloadItems);
                    $info = is_array($res['data']['info'] ?? null) ? $res['data']['info'] : [];

                    // Parse AddErrInfo & AddSucInfo per-person results from AddPersons-Ack
                    $errByCustomId = [];
                    $addErrInfo = $info['AddErrInfo'] ?? $info['errorInfo'] ?? [];
                    if (is_array($addErrInfo)) {
                        foreach ($addErrInfo as $errItem) {
                            if (!is_array($errItem)) {
                                continue;
                            }
                            $errCid = (string) ($errItem['customId'] ?? $errItem['CustomizeID'] ?? $errItem['errorItem'] ?? '');
                            if ($errCid !== '') {
                                $errDesc = (string) ($errItem['errordesc'] ?? $errItem['errdesc'] ?? $errItem['detail'] ?? '');
                                $errCode = (string) ($errItem['errcode'] ?? '');
                                $errByCustomId[$errCid] = trim(($errCode !== '' ? "Code {$errCode}: " : '') . ($errDesc !== '' ? $errDesc : 'Device rejected person enrollment'));
                            }
                        }
                    }

                    $sucCustomIds = [];
                    $addSucInfo = $info['AddSucInfo'] ?? $info['SuccessInfo'] ?? [];
                    if (is_array($addSucInfo)) {
                        foreach ($addSucInfo as $sucItem) {
                            if (is_array($sucItem)) {
                                $sucCid = (string) ($sucItem['customId'] ?? $sucItem['CustomizeID'] ?? '');
                                if ($sucCid !== '') {
                                    $sucCustomIds[$sucCid] = true;
                                }
                            } elseif (is_scalar($sucItem)) {
                                $sucCustomIds[(string) $sucItem] = true;
                            }
                        }
                    }

                    $now = now();
                    $syncTaskRows = [];

                    foreach ($chunk as $person) {
                        $cIdStr = (string) $person->customize_id;
                        $personFailed = empty($res['success'])
                            || isset($errByCustomId[$cIdStr])
                            || (!empty($sucCustomIds) && !empty($errByCustomId) && !isset($sucCustomIds[$cIdStr]));

                        $errMsg = null;
                        if ($personFailed) {
                            $errMsg = $errByCustomId[$cIdStr]
                                ?? ($res['error'] ?? 'AddPersons failed');
                        }

                        $syncTaskRows[] = [
                            'device_id' => $device->device_id,
                            'personnel_id' => $person->id,
                            'action' => 'ADD',
                            'status' => $personFailed ? 'FAILED' : 'COMPLETED',
                            'attempts' => 1,
                            'error_message' => $errMsg,
                            'payload' => json_encode([
                                'person_name' => $person->name,
                                'customize_id' => $person->customize_id,
                            ]),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        if (!$personFailed) {
                            $processedIds[$person->id] = true;
                        } else {
                            $failedIds[$person->id] = true;
                        }
                    }

                    // Perf Task 8.11: Single batched INSERT per 50-person chunk
                    if (!empty($syncTaskRows)) {
                        SyncTask::insert($syncTaskRows);
                    }
                } catch (\Throwable $e) {
                    Log::error("BulkPersonnelSyncJob failed AddPersons to device #{$device->id}: " . $e->getMessage());
                    foreach ($chunk as $person) {
                        $failedIds[$person->id] = true;
                    }
                }
            }
        }

        // If a person failed on any device, classify them in failedIds rather than processedIds
        foreach (array_keys($failedIds) as $fid) {
            unset($processedIds[$fid]);
        }

        // Account for personnel that had no active devices assigned
        foreach ($this->personnelIds as $id) {
            if (!isset($processedIds[$id]) && !isset($failedIds[$id])) {
                $processedIds[$id] = true; // completed with no-op
            }
        }

        if ($campaign) {
            $campaign->incrementProcessed(count($processedIds));
            if (!empty($failedIds)) {
                $campaign->incrementFailed(count($failedIds), "Failed to sync to one or more edge devices.");
            }
            $campaign->markCompleted();
        }
    }

    protected function handleBulkDelete(CameraMqttService $cameraService, AccessControlService $accessControlService, ?BulkCampaign $campaign): void
    {
        $personnelRecords = Personnel::whereIn('id', $this->personnelIds)->get();
        $deviceToCustomIdsMap = [];
        $activeDevices = collect();

        if ($this->targetDeviceId) {
            $targetDevice = Device::where('id', $this->targetDeviceId)->where('is_active', true)->first();
            if ($targetDevice) {
                $activeDevices->put($targetDevice->id, $targetDevice);
                foreach ($personnelRecords as $person) {
                    $deviceToCustomIdsMap[$targetDevice->id][] = (int) $person->customize_id;
                }
            }
        } else {
            $batch = $accessControlService->resolveAuthorizedDevicesBatch($personnelRecords);
            $activeDevices = $batch['devices'];
            $personnelMap = $personnelRecords->keyBy('id');

            foreach ($batch['personnel_device_map'] as $personId => $deviceIds) {
                $person = $personnelMap->get($personId);
                if (!$person) {
                    continue;
                }
                foreach ($deviceIds as $devId) {
                    $deviceToCustomIdsMap[$devId][] = (int) $person->customize_id;
                }
            }
        }

        // 1. Dispatch deletion packets to edge devices
        foreach ($deviceToCustomIdsMap as $deviceId => $customIds) {
            $device = $activeDevices->get($deviceId) ?? Device::find($deviceId);
            if (!$device || !$device->is_active) {
                continue;
            }

            $uniqueCustomIds = array_values(array_unique($customIds));
            if ($device->isWanReversePoll()) {
                DB::transaction(function () use ($device, $uniqueCustomIds) {
                    $nextTaskId = DeviceCommand::nextTaskId();
                    DeviceCommand::create([
                        'device_id' => $device->id,
                        'message_id' => 'WAN-' . strtoupper(Str::random(10)),
                        'task_id' => $nextTaskId,
                        'operator' => 'DeletePerson',
                        'transport' => 'wan_reverse_poll',
                        'status' => 'pending',
                        'payload' => [
                            'OperatorInfo' => [
                                'TotalNum' => count($uniqueCustomIds),
                                'IdType' => 0,
                                'DeviceID' => (string) $device->device_id,
                                'operator' => 'DeletePerson',
                                'CustomizeID' => $uniqueCustomIds,
                            ],
                            'customize_ids' => $uniqueCustomIds,
                        ],
                        'dispatched_at' => now(),
                    ]);
                });
                continue;
            }

            try {
                $cameraService->deletePerson($device, $uniqueCustomIds);
            } catch (\Throwable $e) {
                Log::error("BulkPersonnelSyncJob: Error deleting from device {$device->device_id}: " . $e->getMessage());
            }
        }

        // 2. Remove personnel records from database
        $count = count($this->personnelIds);
        Personnel::whereIn('id', $this->personnelIds)->delete();

        if ($campaign) {
            $campaign->incrementProcessed($count);
            $campaign->markCompleted();
        }
    }
}
