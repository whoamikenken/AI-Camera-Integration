<?php

namespace App\Http\Controllers;

use App\Events\DeviceCommandCompleted;
use App\Events\DeviceStatusUpdated;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\SyncTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WanReversePollingController extends Controller
{
    public const MAX_BATCH_PERSONS = 500;

    /**
     * Enqueue a WAN HTTP Reverse Polling v1.01 command for the next camera heartbeat.
     */
    public static function enqueueCommand(Device $device, string $operator, array $operatorInfo = [], array $meta = []): DeviceCommand
    {
        return DB::transaction(function () use ($device, $operator, $operatorInfo, $meta) {
            $nextTaskId = DeviceCommand::nextTaskId();

            $mergedOperatorInfo = array_merge([
                'DeviceID' => (string) $device->device_id,
                'operator' => $operator,
            ], $operatorInfo);

            // Enforce WAN 500-person batch limit for AddPersons / EditPersonsNew
            if (in_array($operator, ['AddPersons', 'EditPersonsNew'], true)) {
                $personCount = 0;
                foreach (array_keys($mergedOperatorInfo) as $k) {
                    if (str_starts_with((string) $k, 'Personinfo_')) {
                        $personCount++;
                    }
                }
                if ($personCount > self::MAX_BATCH_PERSONS) {
                    throw new \InvalidArgumentException("WAN {$operator} payload exceeds maximum batch size of " . self::MAX_BATCH_PERSONS . ' persons.');
                }
            }

            return DeviceCommand::create([
                'device_id' => $device->id,
                'message_id' => 'WAN-' . strtoupper(Str::random(10)),
                'task_id' => $nextTaskId,
                'operator' => $operator,
                'transport' => 'wan_reverse_poll',
                'status' => 'pending',
                'payload' => array_merge([
                    'OperatorInfo' => $mergedOperatorInfo,
                ], $meta),
                'dispatched_at' => now(),
            ]);
        });
    }

    /**
     * Authenticate WAN reverse polling heartbeat using the shared camera webhook rules.
     */
    protected function authenticate(Request $request, ?Device $device): bool
    {
        $configuredSecret = config('services.camera.webhook_secret');

        if (!empty($configuredSecret)) {
            return $request->header('X-Camera-Secret') === $configuredSecret
                || $request->header('X-Webhook-Secret') === $configuredSecret
                || $request->query('secret') === $configuredSecret
                || $request->bearerToken() === $configuredSecret;
        }

        if ($request->hasHeader('X-Camera-Secret')) {
            return $device && $request->header('X-Camera-Secret') === $device->password;
        }

        if ($request->getUser()) {
            return $device && $device->username === $request->getUser() && $device->password === $request->getPassword();
        }

        if ($device && $device->is_active) {
            $clientIp = $request->ip();
            if ($clientIp === $device->ip_address || (app()->environment('local', 'testing') && in_array($clientIp, ['127.0.0.1', '::1'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle WAN HTTP Reverse Polling heartbeat (POST /crane/heartbeat/{deviceId}).
     */
    public function heartbeat(Request $request, string $deviceId): JsonResponse
    {
        $deviceId = trim($deviceId);
        if ($deviceId === '' || strlen($deviceId) > 64) {
            return response()->json([
                'TimeStamp' => time(),
                'TaskId' => 0,
                'OperatorInfo' => ['operator' => 'none'],
                'error' => 'Invalid DeviceID',
            ], 400);
        }

        $payload = $request->all();
        $info = is_array($payload['info'] ?? null) ? $payload['info'] : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        // Perf Task 8.6: Read active device auth/metadata from Redis cache (invalidated via DeviceObserver)
        $device = Device::findCachedByDeviceId($deviceId);
        $configuredSecret = config('services.camera.webhook_secret');
        $hasAuthHeader = $request->hasHeader('X-Camera-Secret') || $request->hasHeader('Authorization');

        if (!app()->environment('local', 'testing')) {
            if (!$this->authenticate($request, $device)) {
                return response()->json([
                    'TimeStamp' => time(),
                    'TaskId' => 0,
                    'OperatorInfo' => ['operator' => 'none'],
                    'error' => 'Unauthorized',
                ], 401);
            }
        } elseif (!empty($configuredSecret) || $hasAuthHeader) {
            if (!$this->authenticate($request, $device)) {
                return response()->json([
                    'TimeStamp' => time(),
                    'TaskId' => 0,
                    'OperatorInfo' => ['operator' => 'none'],
                    'error' => 'Unauthorized',
                ], 401);
            }
        }

        // SEC-13: Unknown device staged as inactive (is_active = false) and receives idle "none"
        if (!$device) {
            $device = Device::create([
                'device_id' => $deviceId,
                'name' => $info['facesname'] ?? $info['Name'] ?? "Camera {$deviceId}",
                'scheme' => 'wan_http',
                'protocol_mode' => 'wan_http',
                'ip_address' => $request->ip() ?: '127.0.0.1',
                'is_active' => false,
                'last_heartbeat_at' => now(),
            ]);
            Cache::put("device_hb_throttle:{$deviceId}", true, 60);
            Cache::put("device_registered:{$deviceId}", false, 600);

            return $this->idleResponse();
        }

        // Update heartbeat timestamp (60s throttle)
        $throttleKey = "device_hb_throttle:{$deviceId}";
        if (!Cache::has($throttleKey)) {
            $now = now();
            Device::where('id', $device->id)->update(['last_heartbeat_at' => $now]);
            $device->last_heartbeat_at = $now;
            Cache::put($throttleKey, true, 60);
            if ($device->is_active) {
                try {
                    broadcast(new DeviceStatusUpdated($device));
                } catch (\Throwable $e) {
                    Log::warning("WanReversePollingController broadcast warning: " . $e->getMessage());
                }
            }
        }

        if (!$device->is_active) {
            return $this->idleResponse();
        }

        $taskId = (int) ($data['TaskId'] ?? 0);
        $stateCode = (int) ($data['StateCode'] ?? 0);
        $opInfo = is_array($data['OperatorInfo'] ?? null) ? $data['OperatorInfo'] : [];

        // Reconcile currently reported task if TaskId > 0
        if ($taskId > 0) {
            $this->reconcileTask($device, $taskId, $stateCode, $payload, $opInfo);
        }

        // Single in-flight concurrency rule: if camera is executing (StateCode === 1), do not dispatch next task
        if ($stateCode === 1) {
            return $this->idleResponse();
        }

        // Pop next pending WAN reverse poll command in FIFO order
        $nextCommand = DB::transaction(function () use ($device) {
            $cmd = DeviceCommand::where('device_id', $device->id)
                ->where('transport', 'wan_reverse_poll')
                ->where('status', 'pending')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->first();

            if (!$cmd) {
                return null;
            }

            $assignedTaskId = $cmd->task_id ?: DeviceCommand::nextTaskId();
            $cmd->update([
                'task_id' => $assignedTaskId,
                'status' => 'dispatched',
                'dispatched_at' => now(),
            ]);

            return $cmd->fresh();
        });

        if (!$nextCommand) {
            return $this->idleResponse();
        }

        $cmdOperatorInfo = $nextCommand->payload['OperatorInfo'] ?? [
            'DeviceID' => (string) $device->device_id,
            'operator' => $nextCommand->operator,
        ];

        // Enforce 500-person ceiling defensively on outbound WAN batch
        if (in_array($nextCommand->operator, ['AddPersons', 'EditPersonsNew'], true)) {
            $cmdOperatorInfo = $this->capPersonBatch($cmdOperatorInfo, self::MAX_BATCH_PERSONS);
        }

        return response()->json([
            'TimeStamp' => time(),
            'TaskId' => (int) $nextCommand->task_id,
            'OperatorInfo' => $cmdOperatorInfo,
        ]);
    }

    protected function reconcileTask(Device $device, int $taskId, int $stateCode, array $rawPayload, array $opInfo): void
    {
        $command = DeviceCommand::where('device_id', $device->id)
            ->where('transport', 'wan_reverse_poll')
            ->where('task_id', $taskId)
            ->first();

        if (!$command) {
            return;
        }

        $progressText = isset($opInfo['ProgressText']) ? (string) $opInfo['ProgressText'] : null;

        if ($stateCode === 1) {
            $command->markExecuting($progressText);
            return;
        }

        $successCount = (int) ($opInfo['SuccessCount'] ?? 0);
        $errCount = (int) ($opInfo['ErrCount'] ?? 0);
        $errorInfo = is_array($opInfo['errorInfo'] ?? null) ? $opInfo['errorInfo'] : [];
        $successInfo = is_array($opInfo['SuccessInfo'] ?? null) ? $opInfo['SuccessInfo'] : [];

        $effectiveErrCount = max($errCount, count($errorInfo));
        $effectiveSuccessCount = max($successCount, count($successInfo));

        $firstErrDesc = null;
        $errByCustomId = [];
        foreach ($errorInfo as $errItem) {
            if (!is_array($errItem)) {
                continue;
            }
            $desc = (string) ($errItem['errordesc'] ?? $errItem['errdesc'] ?? $errItem['detail'] ?? '');
            $code = (string) ($errItem['errcode'] ?? '');
            $msg = trim(($code !== '' ? "Code {$code}: " : '') . ($desc !== '' ? $desc : 'Device reported error'));
            if ($firstErrDesc === null && $msg !== '') {
                $firstErrDesc = $msg;
            }
            $keyCid = (string) ($errItem['CustomizeID'] ?? $errItem['customId'] ?? $errItem['errorItem'] ?? '');
            if ($keyCid !== '') {
                $errByCustomId[$keyCid] = $msg;
            }
        }

        if ($effectiveErrCount > 0 && $effectiveSuccessCount === 0) {
            $command->markFailed($rawPayload, $firstErrDesc ?: "Task failed with {$effectiveErrCount} error(s)", $opInfo, $progressText);
        } elseif ($effectiveErrCount > 0 && $effectiveSuccessCount > 0) {
            $command->update([
                'status' => 'partial',
                'response' => $rawPayload,
                'result_payload' => $opInfo,
                'progress_text' => $progressText,
                'error_message' => $firstErrDesc ?: "{$effectiveErrCount} item(s) failed, {$effectiveSuccessCount} succeeded",
                'completed_at' => now(),
            ]);
        } else {
            $command->markCompleted($rawPayload, $opInfo, $progressText);
        }

        // Reconcile linked SyncTask rows
        $syncTaskIds = $command->payload['sync_task_ids'] ?? [];
        if (is_array($syncTaskIds) && !empty($syncTaskIds)) {
            $sucCustomIds = [];
            foreach ($successInfo as $sucItem) {
                if (is_array($sucItem)) {
                    $cid = (string) ($sucItem['CustomizeID'] ?? $sucItem['customId'] ?? '');
                    if ($cid !== '') {
                        $sucCustomIds[$cid] = true;
                    }
                } elseif (is_scalar($sucItem)) {
                    $cid = trim((string) $sucItem);
                    if ($cid !== '') {
                        $sucCustomIds[$cid] = true;
                    }
                }
            }

            $tasks = SyncTask::with('personnel:id,customize_id')->whereIn('id', $syncTaskIds)->get();
            $visitorSyncService = app(\App\Services\VisitorSyncService::class);
            foreach ($tasks as $task) {
                $cIdStr = (string) ($task->personnel?->customize_id ?? ($task->payload['customize_id'] ?? ''));
                $itemFailed = ($effectiveErrCount > 0 && $effectiveSuccessCount === 0)
                    || ($cIdStr !== '' && isset($errByCustomId[$cIdStr]))
                    || ($effectiveErrCount > 0 && !empty($sucCustomIds) && $cIdStr !== '' && !isset($sucCustomIds[$cIdStr]));

                $taskErrMsg = null;
                if ($itemFailed) {
                    $taskErrMsg = ($cIdStr !== '' && isset($errByCustomId[$cIdStr]))
                        ? $errByCustomId[$cIdStr]
                        : ($firstErrDesc ?: 'WAN reverse poll task failed');
                    $task->update([
                        'status' => 'FAILED',
                        'error_message' => $taskErrMsg,
                    ]);
                } else {
                    $task->update([
                        'status' => 'COMPLETED',
                        'error_message' => null,
                    ]);
                }

                try {
                    $visitorSyncService->handleSyncTaskOutcome(
                        $task,
                        $task->action,
                        !$itemFailed,
                        $itemFailed ? $taskErrMsg : null,
                        ['info' => $opInfo],
                        is_numeric($cIdStr) ? (int) $cIdStr : null
                    );
                } catch (\Throwable $cbErr) {
                    Log::warning("WanReversePollingController visitor sync callback failed: " . $cbErr->getMessage());
                }
            }
        }

        try {
            broadcast(new DeviceCommandCompleted($command->fresh()));
        } catch (\Throwable $e) {
            Log::warning("WanReversePollingController DeviceCommandCompleted broadcast warning: " . $e->getMessage());
        }
    }

    protected function capPersonBatch(array $operatorInfo, int $limit): array
    {
        $capped = [];
        $count = 0;

        foreach ($operatorInfo as $key => $val) {
            if (str_starts_with((string) $key, 'Personinfo_')) {
                if ($count >= $limit) {
                    continue;
                }
                $capped[$key] = $val;
                $count++;
            } else {
                $capped[$key] = $val;
            }
        }

        $capped['Total'] = $count;

        return $capped;
    }

    protected function idleResponse(): JsonResponse
    {
        return response()->json([
            'TimeStamp' => time(),
            'TaskId' => 0,
            'OperatorInfo' => [
                'operator' => 'none',
            ],
        ]);
    }
}
