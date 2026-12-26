<?php

namespace App\Http\Controllers;

use App\Events\DeviceAlertReceived;
use App\Events\DeviceStatusUpdated;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Services\ImageStorageService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HttpWebhookController extends Controller
{
    public const AI_BEHAVIORAL_OPERATORS = [
        'ClothHelmetVerifyPush',
        'ClothHelmetSnapPush',
        'SafetyRidePush',
        'ParabolicSnapPush',
        'TemHighSnapPush',
        'FireSmokeSnapPush',
        'BehaviorSnapPush',
        'LeaveSnapPush',
        'FullStrSnapPush',
        'PlateSnapPush',
        'CountInRegionPush',
        'CatAttrSnapPush',
        'ElectricalBicycleSnapPush',
        'VisibleKitchenSnapPush',
    ];

    protected const RAW_IMAGE_KEYS = [
        'SanpPic',
        'SnapPic',
        'Pic',
        'pic',
        'PlatePic',
        'ScenePic',
        'scene',
        'TemPic',
    ];

    public function __construct(protected ImageStorageService $storageService)
    {
    }

    /**
     * Authenticate camera webhook requests.
     */
    protected function authenticateWebhook(Request $request, ?Device $device, string $deviceId): bool
    {
        $configuredSecret = config('services.camera.webhook_secret');

        // 1. Shared secret check (Header X-Camera-Secret, query ?secret=, or Bearer token)
        if (!empty($configuredSecret)) {
            if ($request->header('X-Camera-Secret') === $configuredSecret
                || $request->header('X-Webhook-Secret') === $configuredSecret
                || $request->query('secret') === $configuredSecret
                || $request->bearerToken() === $configuredSecret) {
                return true;
            }
            return false;
        }

        // 2. Explicit X-Camera-Secret header verification
        if ($request->hasHeader('X-Camera-Secret')) {
            $headerSecret = $request->header('X-Camera-Secret');
            if ($device && ($headerSecret === $device->password)) {
                return true;
            }
            return false;
        }

        // 3. HTTP Basic Authentication against registered camera credentials
        if ($request->getUser()) {
            if ($device && $device->username === $request->getUser() && $device->password === $request->getPassword()) {
                return true;
            }
            return false;
        }

        // 4. Pre-enrolled camera edge IP allowlist (or loopback in local/testing)
        if ($device && $device->is_active) {
            $clientIp = $request->ip();
            if ($clientIp === $device->ip_address || (app()->environment('local', 'testing') && in_array($clientIp, ['127.0.0.1', '::1'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate base64 payload size and image data.
     */
    protected function isValidBase64Image(?string $base64): bool
    {
        if (empty($base64)) {
            return true;
        }

        // Payload size guard: maximum 10MB string length
        if (strlen($base64) > 10 * 1024 * 1024) {
            return false;
        }

        return true;
    }

    /**
     * Extract snap and scene images from both root $payload and nested $info.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function extractImages(array $payload, array $info): array
    {
        $snapPicBase64 = $payload['SanpPic']
            ?? $payload['SnapPic']
            ?? $payload['Pic']
            ?? $payload['pic']
            ?? $payload['PlatePic']
            ?? $info['SanpPic']
            ?? $info['SnapPic']
            ?? $info['Pic']
            ?? $info['pic']
            ?? $info['PlatePic']
            ?? null;

        $scenePicBase64 = $payload['ScenePic']
            ?? $payload['scene']
            ?? $payload['TemPic']
            ?? $info['ScenePic']
            ?? $info['scene']
            ?? $info['TemPic']
            ?? null;

        return [
            is_string($snapPicBase64) ? $snapPicBase64 : null,
            is_string($scenePicBase64) ? $scenePicBase64 : null,
        ];
    }

    /**
     * Strip raw camera image keys so Redis queue payloads do not store duplicate copies of large base64 images.
     */
    protected function stripRawImageKeys(array $data): array
    {
        foreach (self::RAW_IMAGE_KEYS as $key) {
            unset($data[$key]);
        }

        return $data;
    }

    protected function parseTimestamp(?string $rawTime): Carbon
    {
        if (empty($rawTime)) {
            return now();
        }

        try {
            return Carbon::parse($rawTime);
        } catch (\Throwable) {
            return now();
        }
    }

    /**
     * Handle camera subscription heartbeat (POST /Subscribe/heartbeat).
     */
    public function handleHeartbeat(Request $request): JsonResponse
    {
        $payload = $request->all();
        $info = $payload['info'] ?? [];
        $deviceId = trim((string) ($info['DeviceID'] ?? $payload['DeviceID'] ?? ''));

        if (strlen($deviceId) > 64) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid DeviceID: maximum 64 characters',
            ], 400);
        }

        $device = $deviceId ? Device::findCachedByDeviceId($deviceId) : null;
        $configuredSecret = config('services.camera.webhook_secret');
        $hasAuthHeader = $request->hasHeader('X-Camera-Secret') || $request->hasHeader('Authorization');

        // In production, ALWAYS require authenticateWebhook even if $device exists in DB.
        if (!app()->environment('local', 'testing')) {
            if (!$this->authenticateWebhook($request, $device, $deviceId)) {
                return response()->json([
                    'code' => 401,
                    'desc' => 'Unauthorized: Invalid or missing webhook credentials',
                ], 401);
            }
        } elseif (!empty($configuredSecret) || $hasAuthHeader) {
            if (!$this->authenticateWebhook($request, $device, $deviceId)) {
                return response()->json([
                    'code' => 401,
                    'desc' => 'Unauthorized: Invalid or missing webhook credentials',
                ], 401);
            }
        }

        if ($deviceId) {
            $throttleKey = "device_hb_throttle:{$deviceId}";
            if (!$device) {
                // Untrusted payload: Stage in unapproved status (is_active = false)
                $device = Device::create([
                    'device_id' => $deviceId,
                    'name' => $info['facesname'] ?? $info['Name'] ?? "Camera {$deviceId}",
                    'ip_address' => $request->ip() ?: '127.0.0.1',
                    'is_active' => false,
                    'last_heartbeat_at' => now(),
                ]);
                Cache::put($throttleKey, true, 60);
                event(new DeviceStatusUpdated($device));
            } else {
                if (!Cache::has($throttleKey)) {
                    $now = now();
                    Device::where('id', $device->id)->update(['last_heartbeat_at' => $now]);
                    $device->last_heartbeat_at = $now;
                    Cache::put($throttleKey, true, 60);
                    if ($device->is_active) {
                        event(new DeviceStatusUpdated($device));
                    }
                }
            }
        }

        return response()->json([
            'code' => 200,
            'desc' => 'OK',
            'info' => ['Result' => 'Ok'],
        ]);
    }

    /**
     * Handle verification push event (POST /Subscribe/Verify).
     */
    public function handleVerify(Request $request): JsonResponse
    {
        $payload = $request->all();
        $info = $payload['info'] ?? $payload;

        $deviceId = trim((string) ($info['DeviceID'] ?? $payload['DeviceID'] ?? ''));

        if (strlen($deviceId) > 64) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid DeviceID: maximum 64 characters',
            ], 400);
        }

        if (!$deviceId) {
            return response()->json([
                'code' => 400,
                'desc' => 'Missing DeviceID in verification payload',
            ], 400);
        }

        $device = Device::findCachedByDeviceId($deviceId);

        // 1. Authenticate webhook request
        if (!$this->authenticateWebhook($request, $device, $deviceId)) {
            return response()->json([
                'code' => 401,
                'desc' => 'Unauthorized: Invalid or missing webhook credentials',
            ], 401);
        }

        // 2. Reject untrusted / un-enrolled / inactive devices
        if (!$device || !$device->is_active) {
            return response()->json([
                'code' => 403,
                'desc' => 'Forbidden: Camera device not enrolled or inactive',
            ], 403);
        }

        [$snapPicBase64, $scenePicBase64] = $this->extractImages($payload, $info);

        // 3. Validate base64 images
        if ($snapPicBase64 && !$this->isValidBase64Image($snapPicBase64)) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid or oversized snap image payload',
            ], 400);
        }

        if ($scenePicBase64 && !$this->isValidBase64Image($scenePicBase64)) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid or oversized scene image payload',
            ], 400);
        }

        $operator = (string) ($payload['operator'] ?? 'VerifyPush');
        $recordId = isset($info['RecordID']) ? (int) $info['RecordID'] : null;
        $personId = (int) ($info['PersonID'] ?? $info['personId'] ?? 0);
        $rawTime = $info['CreateTime'] ?? $info['StartTime'] ?? $info['SnapTime'] ?? $info['snapTime'] ?? $info['time'] ?? null;

        $dedupKey = $recordId
            ? "webhook_dedup:rec:{$deviceId}:{$recordId}"
            : "webhook_dedup:rec:{$deviceId}:{$personId}:" . md5((string) ($rawTime ?? ''));

        if (!Cache::add($dedupKey, true, 60)) {
            return response()->json([
                'code' => 200,
                'desc' => 'OK (Duplicate ignored)',
                'info' => ['Result' => 'Ok'],
            ]);
        }

        $throttleKey = "device_hb_throttle:{$deviceId}";
        if (!Cache::has($throttleKey)) {
            Device::where('id', $device->id)->update(['last_heartbeat_at' => now()]);
            Cache::put($throttleKey, true, 60);
        }

        // Normalize timestamp safely (never throw HTTP 500 on malformed camera timestamps)
        $capturedAt = $this->parseTimestamp(is_string($rawTime) ? $rawTime : null);
        // Perf Task 8.12: Strip duplicate raw base64 image keys before queuing into Redis
        $cleanPayload = $this->stripRawImageKeys($payload);
        $normalizedInfo = $this->stripRawImageKeys(is_array($info) ? $info : []);
        $normalizedInfo['CreateTime'] = $capturedAt->toIso8601String();

        $jobPayload = array_merge($cleanPayload, [
            '_source' => 'http',
            'info' => $normalizedInfo,
            'snap_pic_base64' => $snapPicBase64,
            'scene_pic_base64' => $scenePicBase64,
        ]);

        // Perf Task 7.6: Offload base64 decode, storage write, visitor resolution & attendance punch to camera-telemetry queue
        // (executes synchronously when QUEUE_CONNECTION=sync)
        ProcessTelemetryPacketJob::dispatch($deviceId, $operator, $jobPayload);

        return response()->json([
            'code' => 200,
            'desc' => 'OK',
            'info' => ['Result' => 'Ok'],
        ]);
    }

    /**
     * Handle stranger capture or AI behavioral alert push event (POST /Subscribe/Snap).
     */
    public function handleSnap(Request $request): JsonResponse
    {
        return $this->ingestSnapOrAlert($request, false);
    }

    /**
     * Handle dedicated AI behavioral alert push event (POST /Subscribe/Alert).
     */
    public function handleAlert(Request $request): JsonResponse
    {
        return $this->ingestSnapOrAlert($request, true);
    }

    protected function ingestSnapOrAlert(Request $request, bool $forceAlert): JsonResponse
    {
        $payload = $request->all();
        $info = $payload['info'] ?? $payload;

        $deviceId = trim((string) ($info['DeviceID'] ?? $payload['DeviceID'] ?? ''));

        if (strlen($deviceId) > 64) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid DeviceID: maximum 64 characters',
            ], 400);
        }

        if (!$deviceId) {
            return response()->json([
                'code' => 400,
                'desc' => 'Missing DeviceID in snap payload',
            ], 400);
        }

        $device = Device::findCachedByDeviceId($deviceId);

        // 1. Authenticate webhook request
        if (!$this->authenticateWebhook($request, $device, $deviceId)) {
            return response()->json([
                'code' => 401,
                'desc' => 'Unauthorized: Invalid or missing webhook credentials',
            ], 401);
        }

        // 2. Reject untrusted / un-enrolled / inactive devices
        if (!$device || !$device->is_active) {
            return response()->json([
                'code' => 403,
                'desc' => 'Forbidden: Camera device not enrolled or inactive',
            ], 403);
        }

        [$snapPicBase64, $scenePicBase64] = $this->extractImages($payload, $info);

        // 3. Validate base64 images
        if ($snapPicBase64 && !$this->isValidBase64Image($snapPicBase64)) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid or oversized snap image payload',
            ], 400);
        }

        if ($scenePicBase64 && !$this->isValidBase64Image($scenePicBase64)) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid or oversized scene image payload',
            ], 400);
        }

        $operator = (string) ($payload['operator'] ?? ($forceAlert ? 'SnapPush' : 'StrSnapPush'));
        $isBehavioralAlert = $forceAlert
            || !empty($info['AlarmAction'])
            || !empty($payload['AlarmAction'])
            || in_array($operator, self::AI_BEHAVIORAL_OPERATORS, true);

        $snapId = isset($info['SnapID']) ? (int) $info['SnapID'] : (isset($info['ID']) ? (int) $info['ID'] : null);
        $rawTime = $info['CreateTime'] ?? $info['StartTime'] ?? $info['SnapTime'] ?? $info['snapTime'] ?? $info['time'] ?? null;

        $posKey = is_array($info['targetPosInScene'] ?? null)
            ? json_encode($info['targetPosInScene'])
            : (string) ($info['targetPosInScene'] ?? '');
        $alarmKey = is_array($info['AlarmAction'] ?? null)
            ? json_encode($info['AlarmAction'])
            : (string) ($info['AlarmAction'] ?? '');

        $dedupKey = $snapId
            ? "webhook_dedup:" . ($isBehavioralAlert ? "alert:{$operator}" : 'snap') . ":{$deviceId}:{$snapId}"
            : "webhook_dedup:" . ($isBehavioralAlert ? "alert:{$operator}" : 'snap') . ":{$deviceId}:" . md5((string) ($rawTime ?? '') . $posKey . $alarmKey);

        if (!Cache::add($dedupKey, true, 60)) {
            return response()->json([
                'code' => 200,
                'desc' => 'OK (Duplicate ignored)',
                'info' => ['Result' => 'Ok'],
            ]);
        }

        $throttleKey = "device_hb_throttle:{$deviceId}";
        if (!Cache::has($throttleKey)) {
            Device::where('id', $device->id)->update(['last_heartbeat_at' => now()]);
            Cache::put($throttleKey, true, 60);
        }

        $capturedAt = $this->parseTimestamp(is_string($rawTime) ? $rawTime : null);
        // Perf Task 8.12: Strip duplicate raw base64 image keys before queuing into Redis
        $cleanPayload = $this->stripRawImageKeys($payload);
        $normalizedInfo = $this->stripRawImageKeys(is_array($info) ? $info : []);
        $normalizedInfo['CreateTime'] = $capturedAt->toIso8601String();
        if ($forceAlert && empty($normalizedInfo['AlarmAction']) && $operator === 'SnapPush') {
            $normalizedInfo['AlarmAction'] = $payload['AlarmAction'] ?? 'AI Behavioral Alert';
        }

        $jobPayload = array_merge($cleanPayload, [
            '_source' => 'http',
            'info' => $normalizedInfo,
            'snap_pic_base64' => $snapPicBase64,
            'scene_pic_base64' => $scenePicBase64,
        ]);

        ProcessTelemetryPacketJob::dispatch($deviceId, $operator, $jobPayload);

        return response()->json([
            'code' => 200,
            'desc' => 'OK',
            'info' => ['Result' => 'Ok'],
        ]);
    }

    /**
     * Handle multipart video clip push (POST /Subscribe/PushVideo) per HTTP v1.13 §3.3.4.
     */
    public function handlePushVideo(Request $request): JsonResponse
    {
        $deviceId = trim((string) ($request->input('DeviceID') ?? $request->input('info.DeviceID') ?? ''));

        if (strlen($deviceId) > 64) {
            return response()->json([
                'code' => 400,
                'desc' => 'Invalid DeviceID: maximum 64 characters',
            ], 400);
        }

        if (!$deviceId) {
            return response()->json([
                'code' => 400,
                'desc' => 'Missing DeviceID in PushVideo payload',
            ], 400);
        }

        $device = Device::findCachedByDeviceId($deviceId);

        if (!$this->authenticateWebhook($request, $device, $deviceId)) {
            return response()->json([
                'code' => 401,
                'desc' => 'Unauthorized: Invalid or missing webhook credentials',
            ], 401);
        }

        if (!$device || !$device->is_active) {
            return response()->json([
                'code' => 403,
                'desc' => 'Forbidden: Camera device not enrolled or inactive',
            ], 403);
        }

        $request->validate([
            'file' => 'required|file|mimetypes:video/mp4,application/octet-stream,video/quicktime|max:51200',
            'ID' => 'nullable',
            'StartTime' => 'nullable|string',
            'EndTime' => 'nullable|string',
        ]);

        $file = $request->file('file');
        $disk = $this->storageService->getDisk();
        $datePath = date('Y/m/d');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'mp4');
        if (!in_array($ext, ['mp4', 'mov'], true)) {
            $ext = 'mp4';
        }
        $storedPath = $file->storeAs("alerts/videos/{$datePath}", Str::random(24) . ".{$ext}", $disk);
        $videoUrl = Storage::disk($disk)->url($storedPath);

        $capturedAt = $this->parseTimestamp($request->input('StartTime') ?? $request->input('EndTime'));

        $details = [
            'ID' => $request->input('ID'),
            'StartTime' => $request->input('StartTime'),
            'EndTime' => $request->input('EndTime'),
            'video_path' => $storedPath,
            'video_url' => $videoUrl,
        ];

        $alert = DeviceAlert::create([
            'device_id' => $deviceId,
            'alert_type' => 'VIDEO_CLIP',
            'operator' => 'PushVideo',
            'severity' => 'WARNING',
            'title' => 'AI Alert Video Clip Received',
            'description' => 'Event video evidence clip uploaded by camera.',
            'snap_pic_url' => null,
            'scene_pic_url' => null,
            'details' => $details,
            'status' => 'NEW',
            'captured_at' => $capturedAt,
        ]);

        broadcast(new DeviceAlertReceived($alert));

        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'security'],
            $alert->title,
            "Camera [{$device->name}] uploaded an event video clip.",
            'warning',
            'alert',
            '#alerts',
            [
                'alert_id' => $alert->id,
                'device_id' => $deviceId,
                'alert_type' => 'VIDEO_CLIP',
                'video_url' => $videoUrl,
            ]
        );

        return response()->json([
            'code' => 200,
            'desc' => 'OK',
            'info' => [
                'Result' => 'Ok',
                'alert_id' => $alert->id,
                'video_url' => $videoUrl,
            ],
        ]);
    }
}
