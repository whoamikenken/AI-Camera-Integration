<?php

namespace App\Jobs;

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Personnel;
use App\Models\SyncTask;
use App\Services\AccessScheduleEvaluator;
use App\Services\CameraMqttService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SyncDevicePersonnelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 5;

    public function __construct(
        public int|string $deviceId,
        public ?int $personnelId = null,
        public string $action = 'ADD', // 'ADD', 'EDIT', 'DELETE'
        public ?int $customizeIdToDelete = null,
        public ?int $existingSyncTaskId = null,
        public ?string $personName = null
    ) {
        $this->onQueue('camera-sync');
    }

    public function handle(CameraMqttService $cameraService): void
    {
        $device = is_numeric($this->deviceId)
            ? Device::find($this->deviceId)
            : Device::where('device_id', $this->deviceId)->first();

        if (!$device || !$device->is_active) {
            Log::info("SyncDevicePersonnelJob: Device {$this->deviceId} not found or inactive, skipping sync.");
            return;
        }

        $person = $this->personnelId ? Personnel::find($this->personnelId) : null;
        $existingTask = $this->existingSyncTaskId ? SyncTask::find($this->existingSyncTaskId) : null;
        $existingPayload = is_array($existingTask?->payload) ? $existingTask->payload : [];

        $cId = (int) ($this->customizeIdToDelete
            ?? ($person ? $person->customize_id : null)
            ?? ($existingPayload['customize_id'] ?? $this->personnelId));
        $resolvedName = $person?->name ?? $this->personName ?? ($existingPayload['person_name'] ?? null);
        $personnelIdForTask = $person ? $person->id : null;

        $snapshotPayload = array_merge($existingPayload, array_filter([
            'person_name' => $resolvedName,
            'customize_id' => $cId ?: null,
        ], fn ($v) => $v !== null));

        if ($existingTask) {
            $updateAttrs = [
                'status' => 'PROCESSING',
                'error_message' => null,
                'payload' => $snapshotPayload ?: null,
            ];
            if ($existingTask->status !== 'PENDING') {
                $updateAttrs['attempts'] = $existingTask->attempts + 1;
            }
            $existingTask->update($updateAttrs);
            $task = $existingTask->fresh();
        } else {
            $task = SyncTask::create([
                'device_id' => $device->device_id,
                'personnel_id' => $personnelIdForTask,
                'action' => $this->action,
                'status' => 'PROCESSING',
                'attempts' => 1,
                'payload' => $snapshotPayload ?: null,
            ]);
        }

        // WAN HTTP Reverse Polling v1.01 transport: enqueue command for next camera heartbeat
        if ($device->isWanReversePoll()) {
            $this->enqueueWanReversePoll($device, $task, $person, $cId, $cameraService);
            return;
        }

        try {
            if ($this->action === 'DELETE') {
                $payload = [
                    'operator' => 'DelPerson',
                    'info' => [
                        'facesluiceId' => $device->device_id,
                        'customId' => (string) $cId,
                        'CustomizeID' => [$cId],
                    ],
                ];

                Log::info("SyncDevicePersonnelJob [SyncTask #{$task->id}]: Dispatching MQTT {$this->action} payload to device {$device->device_id}", [
                    'sync_task_id' => $task->id,
                    'device_id' => $device->device_id,
                    'personnel_id' => $this->personnelId,
                    'customize_id' => $cId,
                    'action' => $this->action,
                    'payload' => $payload,
                ]);

                $res = $cameraService->deletePerson($device, [$cId]);
            } else {
                if (!$person) {
                    $task->update([
                        'status' => 'FAILED',
                        'error_message' => 'Personnel record not found',
                    ]);
                    Log::error("SyncDevicePersonnelJob [SyncTask #{$task->id}]: Personnel record #{$this->personnelId} not found, aborting sync to device {$device->device_id}");
                    return;
                }

                $effectivePerson = $this->applyScheduleWindow($person, $device);
                $info = $cameraService->buildPersonnelInfo($effectivePerson);
                $payload = [
                    'operator' => 'EditPerson',
                    'info' => array_merge([
                        'facesluiceId' => $device->device_id,
                    ], $info),
                ];

                $loggablePayload = $payload;
                if (!empty($loggablePayload['info']['pic'])) {
                    $loggablePayload['info']['pic'] = '[Base64 Image: ' . strlen($loggablePayload['info']['pic']) . ' chars]';
                }

                Log::info("SyncDevicePersonnelJob [SyncTask #{$task->id}]: Dispatching MQTT {$this->action} payload to device {$device->device_id}", [
                    'sync_task_id' => $task->id,
                    'device_id' => $device->device_id,
                    'personnel_id' => $this->personnelId,
                    'personnel_name' => $person->name,
                    'customize_id' => $person->customize_id,
                    'action' => $this->action,
                    'payload' => $loggablePayload,
                ]);

                $res = $cameraService->addOrUpdatePerson($device, $effectivePerson);
            }

            if ($res['success']) {
                $task->update([
                    'status' => 'COMPLETED',
                    'error_message' => null,
                ]);
                Log::info("SyncDevicePersonnelJob [SyncTask #{$task->id}]: MQTT sync successful for person {$this->personnelId} on device {$device->device_id}", [
                    'sync_task_id' => $task->id,
                    'device_id' => $device->device_id,
                    'response_code' => $res['code'] ?? 200,
                    'message_id' => $res['message_id'] ?? null,
                ]);

                try {
                    app(\App\Services\VisitorSyncService::class)->handleSyncTaskOutcome(
                        $task,
                        $this->action,
                        true,
                        null,
                        is_array($res['data'] ?? null) ? $res['data'] : null,
                        $cId
                    );
                } catch (\Throwable $cbErr) {
                    Log::warning("SyncDevicePersonnelJob visitor sync callback failed: " . $cbErr->getMessage());
                }
            } else {
                $errMsg = $res['error'] ?? "Error code {$res['code']}";
                $task->update([
                    'status' => 'FAILED',
                    'error_message' => $errMsg,
                ]);
                Log::warning("SyncDevicePersonnelJob [SyncTask #{$task->id}]: MQTT sync failed for person {$this->personnelId} on device {$device->device_id}: " . ($res['error'] ?? 'Unknown'), [
                    'sync_task_id' => $task->id,
                    'device_id' => $device->device_id,
                    'error' => $res['error'] ?? null,
                    'response_code' => $res['code'] ?? null,
                ]);

                try {
                    app(\App\Services\VisitorSyncService::class)->handleSyncTaskOutcome(
                        $task,
                        $this->action,
                        false,
                        $errMsg,
                        is_array($res['data'] ?? null) ? $res['data'] : null,
                        $cId
                    );
                } catch (\Throwable $cbErr) {
                    Log::warning("SyncDevicePersonnelJob visitor sync failure callback error: " . $cbErr->getMessage());
                }
            }
        } catch (\Throwable $e) {
            $task->update([
                'status' => 'FAILED',
                'error_message' => $e->getMessage(),
            ]);
            try {
                app(\App\Services\VisitorSyncService::class)->handleSyncTaskOutcome(
                    $task,
                    $this->action,
                    false,
                    $e->getMessage(),
                    null,
                    $cId
                );
            } catch (\Throwable $cbErr) {
                Log::warning("SyncDevicePersonnelJob visitor exception callback error: " . $cbErr->getMessage());
            }
            Log::error("SyncDevicePersonnelJob [SyncTask #{$task->id}]: Exception on device {$device->device_id}: " . $e->getMessage(), [
                'sync_task_id' => $task->id,
                'device_id' => $device->device_id,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function enqueueWanReversePoll(Device $device, SyncTask $task, ?Personnel $person, int $cId, CameraMqttService $cameraService): void
    {
        if ($this->action !== 'DELETE' && !$person) {
            $task->update([
                'status' => 'FAILED',
                'error_message' => 'Personnel record not found',
            ]);
            return;
        }

        if ($this->action === 'DELETE') {
            $operator = 'DeletePerson';
            $operatorInfo = [
                'TotalNum' => 1,
                'IdType' => 0,
                'DeviceID' => (string) $device->device_id,
                'operator' => 'DeletePerson',
                'CustomizeID' => [$cId],
            ];
        } else {
            $operator = $this->action === 'EDIT' ? 'EditPersonsNew' : 'AddPersons';
            $effectivePerson = $this->applyScheduleWindow($person, $device);
            $personPayload = static::formatWanPersonInfo($effectivePerson, $cameraService);
            $operatorInfo = [
                'Total' => 1,
                'DeviceID' => (string) $device->device_id,
                'operator' => $operator,
                'Personinfo_0' => $personPayload,
            ];
        }

        DB::transaction(function () use ($device, $task, $operator, $operatorInfo, $cId) {
            $nextTaskId = ((int) DeviceCommand::max('task_id')) + 1;

            DeviceCommand::create([
                'device_id' => $device->id,
                'message_id' => 'WAN-' . strtoupper(Str::random(10)),
                'task_id' => $nextTaskId,
                'operator' => $operator,
                'transport' => 'wan_reverse_poll',
                'status' => 'pending',
                'payload' => [
                    'OperatorInfo' => $operatorInfo,
                    'sync_task_ids' => [$task->id],
                    'customize_ids' => [$cId],
                ],
                'dispatched_at' => now(),
            ]);
        });
    }

    public static function formatWanPersonInfo(Personnel $person, ?CameraMqttService $cameraService = null): array
    {
        $info = [
            'PersonType' => (int) $person->person_type,
            'Name' => $person->name,
            'Gender' => (int) $person->gender,
            'Nation' => 0,
            'CardType' => 0,
            'Tempvalid' => (int) ($person->temp_valid ?? 0),
            'CustomizeID' => (int) $person->customize_id,
            'PersonUUID' => (string) $person->person_uuid,
            'isCheckSimilarity' => 0,
            'ValidBegin' => $person->valid_begin ? $person->valid_begin->format('Y-m-d\TH:i:s') : '2024-01-01T00:00:00',
            'ValidEnd' => $person->valid_end ? $person->valid_end->format('Y-m-d\TH:i:s') : '2038-12-31T23:59:59',
        ];

        if (!empty($person->id_card)) {
            $info['IdCard'] = $person->id_card;
        }
        if (!empty($person->birthday)) {
            $info['Birthday'] = $person->birthday->format('Y-m-d');
        }
        if (!empty($person->tel_num)) {
            $info['Telnum'] = $person->tel_num;
        }
        if (!empty($person->native)) {
            $info['Native'] = $person->native;
        }
        if (!empty($person->address)) {
            $info['Address'] = $person->address;
        }
        if (!empty($person->notes)) {
            $info['Notes'] = $person->notes;
        }
        if (!empty($person->mj_card_no)) {
            $info['MjCardNo'] = $person->mj_card_no;
        }
        if ($person->mj_card_from !== null) {
            $info['MjCardFrom'] = (int) $person->mj_card_from;
        }

        $photoUrl = !empty($person->photo_path) ? $person->photo_url : null;
        if (is_string($photoUrl) && preg_match('#^https?://#i', $photoUrl)) {
            $info['picURI'] = $photoUrl;
        } elseif (!empty($person->photo_base64)) {
            $info['picinfo'] = $person->photo_base64;
        }

        return $info;
    }

    /**
     * Apply time-bounded schedule window overrides to an in-memory clone of the Personnel model
     * when an active AccessScheduleRule is attached to this personnel + device assignment.
     */
    protected function applyScheduleWindow(Personnel $person, Device $device): Personnel
    {
        $window = app(AccessScheduleEvaluator::class)->computeValidWindow($person, $device);
        if (! $window) {
            return $person;
        }

        $bounded = clone $person;
        $bounded->temp_valid = (int) $window['temp_valid'];
        $bounded->valid_begin = $window['valid_begin'];
        $bounded->valid_end = $window['valid_end'];

        return $bounded;
    }
}
