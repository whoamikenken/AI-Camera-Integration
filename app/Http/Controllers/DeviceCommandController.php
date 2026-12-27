<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkRebootDeviceRequest;
use App\Http\Requests\BulkSyncMqttDeviceRequest;
use App\Jobs\BulkDeviceCampaignJob;
use App\Models\BulkCampaign;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Services\CameraService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class DeviceCommandController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(protected CameraService $cameraService)
    {
    }

    public function streamCredentials(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'view', $device)) {
            return $this->forbiddenResponse();
        }

        $rawHost = trim((string) ($device->ip_address ?: ''));
        $host = preg_replace('#^(https?|wss?)://#i', '', rtrim($rawHost, '/'));
        $host = explode(':', explode('/', $host)[0])[0];
        $isHttps = ($device->scheme === 'https') || str_contains(strtolower($host), '.cloud');

        return response()->json([
            'success' => true,
            'device_id' => $device->device_id,
            'username' => $device->username ?: 'admin',
            'password' => $device->password ?: 'admin',
            'scheme' => $device->scheme ?: ($isHttps ? 'https' : 'http'),
            'ws_scheme' => $isHttps ? 'wss' : 'ws',
            'host' => $host,
            'port' => $device->port ?: ($isHttps ? 443 : 8080),
        ]);
    }

    public function testConnection(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->testConnection($device);

        if ($result['success']) {
            $device->update(['last_heartbeat_at' => now()]);
        }

        return response()->json($result);
    }

    public function reboot(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        if ($request->boolean('async') || $request->hasHeader('Prefer')) {
            $command = $this->cameraService->dispatchCommandAsync($device, 'RebootDevice', ['IsRebootDevice' => 1]);

            return response()->json([
                'success' => true,
                'status' => 'PENDING',
                'message' => 'Reboot command dispatched asynchronously',
                'command' => $command,
            ], 202);
        }

        $result = $this->cameraService->rebootDevice($device);

        return response()->json($result);
    }

    public function commandStatus(Request $request, DeviceCommand $command): JsonResponse
    {
        $device = $command->device ?? ($command->device_id ? Device::where('device_id', $command->device_id)->first() : null);
        if ($device && ! $this->authorizeDeviceAction($request, 'view', $device)) {
            return $this->forbiddenResponse();
        }

        return response()->json([
            'success' => true,
            'data' => $command,
            'command' => $command,
        ]);
    }

    public function syncMqtt(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $params = $request->validate([
            'MQEnable' => 'nullable|integer|in:0,1',
            'MQAddr' => 'nullable|string',
            'MQPort' => 'nullable|integer',
            'MQTopic' => 'nullable|string',
            'MQUser' => 'nullable|string',
            'MQPwd' => 'nullable|string',
            'MQCloudID' => 'nullable|string',
            'StrangerUploadType' => 'nullable|integer',
            'RecordUploadType' => 'nullable|integer',
            'KeepAliveInterval' => 'nullable|integer',
            'BasicTopic' => 'nullable|string',
            'HeartbeatTopic' => 'nullable|string',
            'ResumefromBreakpoint' => 'nullable|integer',
        ]);

        $result = $this->cameraService->configureMqtt($device, $params);

        if ($result['success'] && ! empty($params['MQTopic'])) {
            $device->update(['mqtt_topic' => $params['MQTopic']]);
        }

        return response()->json($result);
    }

    public function getMqttParam(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->getMqttParam($device);

        return response()->json($result);
    }

    public function getSysParam(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->getSysParam($device);

        return response()->json($result);
    }

    public function setSysParam(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $params = $request->validate([
            'Name' => 'nullable|string|max:128',
            'Volume' => 'nullable|integer|min:0|max:100',
            'VerifySuccAudio' => 'nullable|integer|min:0|max:10',
            'VerifyFailAudio' => 'nullable|integer|min:0|max:10',
            'StrangerAudio' => 'nullable|integer|min:0|max:10',
            'DisplayMode' => 'nullable|integer|min:0|max:10',
            'WiegandType' => 'nullable|integer|min:0|max:20',
            'WiegandMode' => 'nullable|integer|min:0|max:10',
            'DoorOpenTime' => 'nullable|integer|min:1|max:3600',
            'ScreenBrightness' => 'nullable|integer|min:0|max:100',
            'ScreensaverTime' => 'nullable|integer|min:0|max:86400',
            'Threshold' => 'nullable|numeric|min:0|max:100',
            'LiveThreshold' => 'nullable|numeric|min:0|max:100',
            'RebootHour' => 'nullable|integer|min:0|max:23',
            'RebootMinute' => 'nullable|integer|min:0|max:59',
        ]);

        $result = $this->cameraService->setSysParam($device, $params);

        if ($result['success'] && ! empty($params['Name'])) {
            $device->update(['name' => $params['Name']]);
        }

        return response()->json($result);
    }

    public function setSysTime(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $time = $request->input('time');
        $result = $this->cameraService->setSysTime($device, $time);

        return response()->json($result);
    }

    public function manualPushRecords(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $request->validate([
            'time_s' => 'required|string',
            'time_e' => 'required|string',
            'subscribe_addr' => 'nullable|string',
        ]);

        $result = $this->cameraService->manualPushRecords(
            $device,
            $request->input('time_s'),
            $request->input('time_e'),
            $request->input('subscribe_addr')
        );

        return response()->json($result);
    }

    public function manualPushSnaps(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $request->validate([
            'time_s' => 'required|string',
            'time_e' => 'required|string',
            'subscribe_addr' => 'nullable|string',
        ]);

        $result = $this->cameraService->manualPushSnaps(
            $device,
            $request->input('time_s'),
            $request->input('time_e'),
            $request->input('subscribe_addr')
        );

        return response()->json($result);
    }

    public function factoryReset(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $netPar = (int) $request->input('default_net_par', 0);
        $person = (int) $request->input('default_person', 1);

        $result = $this->cameraService->setFactoryDefault($device, $netPar, $person);

        return response()->json($result);
    }

    public function deleteAllPersons(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->deleteAllPersonnel($device);

        return response()->json($result);
    }

    public function deletePerson(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $validated = $request->validate([
            'customize_id' => 'required|integer',
        ]);

        $cId = (int) $validated['customize_id'];
        $result = $this->cameraService->deletePerson($device, [$cId]);

        // Remove from cached edge roster if present
        $cachedRoster = Cache::get("camera_edge_roster:{$device->device_id}");
        if (is_array($cachedRoster)) {
            $updatedRoster = array_values(array_filter($cachedRoster, fn ($id) => (int) $id !== $cId));
            Cache::put("camera_edge_roster:{$device->device_id}", $updatedRoster, 86400);
        }

        return response()->json($result);
    }

    public function searchCameraList(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $beginNo = (int) $request->input('begin_no', 0);
        $count = (int) $request->input('count', 50);

        $result = $this->cameraService->searchPersonList($device, $beginNo, $count);

        return response()->json($result);
    }

    public function subscribe(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $topics = $request->input('topics', ['Snap', 'VerifyWithSnap']);
        $subscribeAddr = $request->input('subscribe_addr');
        $urls = $request->input('urls');
        $beatInterval = (int) $request->input('beat_interval', 30);
        $resumeFromBreakpoint = (int) $request->input('resume_from_breakpoint', 1);

        $result = $this->cameraService->subscribe($device, $topics, $subscribeAddr, $urls, $beatInterval, $resumeFromBreakpoint);

        return response()->json($result);
    }

    public function unsubscribe(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $topics = $request->input('topics', ['Snap', 'VerifyWithSnap']);
        $result = $this->cameraService->unsubscribe($device, $topics);

        return response()->json($result);
    }

    public function getSubscribe(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->getSubscribe($device);

        return response()->json($result);
    }

    public function getDeviceInformation(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->getDeviceInformation($device);

        return response()->json($result);
    }

    public function searchPerson(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $searchId = $request->input('search_id', '');
        $searchType = (int) $request->input('search_type', 0);
        $picture = (int) $request->input('picture', 0);

        $result = $this->cameraService->searchPerson($device, $searchId, $searchType, $picture);

        return response()->json($result);
    }

    public function searchPersonNum(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->searchPersonNum($device);

        return response()->json($result);
    }

    public function upgradeFirmware(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:128',
            'path' => 'nullable|url|required_without:url',
            'url' => 'nullable|url|required_without:path',
            'upgrade_type' => 'nullable|integer|in:1,2',
        ]);

        $firmwareUrl = (string) ($validated['path'] ?? $validated['url']);
        $firmwareName = ! empty($validated['name'])
            ? (string) $validated['name']
            : (basename((string) parse_url($firmwareUrl, PHP_URL_PATH)) ?: 'firmware.udx');
        $upgradeType = (int) ($validated['upgrade_type'] ?? 1);

        $result = $this->cameraService->upgradeFirmware($device, $firmwareName, $firmwareUrl, $upgradeType);
        $statusCode = ! empty($result['success'])
            ? 200
            : (((int) ($result['code'] ?? 502) >= 400) ? (int) $result['code'] : 502);

        return response()->json($result, $statusCode);
    }

    public function getHandSharkData(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $result = $this->cameraService->getHandSharkData($device);

        return response()->json($result);
    }

    public function setHandSharkData(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $handshakeInfo = $request->input('handshake_info', $request->all());
        $result = $this->cameraService->setHandSharkData($device, $handshakeInfo);

        return response()->json($result);
    }

    public function getCount(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'manage', $device)) {
            return $this->forbiddenResponse();
        }

        $type = (int) $request->input('type', 0);
        $direction = (int) $request->input('direction', 0);

        $result = $this->cameraService->getCount($device, $type, $direction);

        return response()->json($result);
    }

    public function bulkReboot(BulkRebootDeviceRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->canAccessAllDevices($request, $validated['device_ids'])) {
            return $this->forbiddenResponse('Unauthorized to reboot devices outside your organization.');
        }

        $campaign = BulkCampaign::create([
            'user_id' => $request->user()?->id,
            'campaign_type' => 'reboot_fleet',
            'total_items' => count($validated['device_ids']),
            'processed_items' => 0,
            'failed_items' => 0,
            'status' => 'pending',
            'payload' => [
                'device_ids' => $validated['device_ids'],
            ],
        ]);

        BulkDeviceCampaignJob::dispatch($campaign->id);

        return response()->json([
            'campaign_id' => $campaign->id,
            'message' => 'Fleet bulk reboot campaign queued.',
            'data' => $campaign,
        ], 202);
    }

    public function bulkSyncMqtt(BulkSyncMqttDeviceRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (! $this->canAccessAllDevices($request, $validated['device_ids'])) {
            return $this->forbiddenResponse('Unauthorized to update MQTT config for devices outside your organization.');
        }

        $campaign = BulkCampaign::create([
            'user_id' => $request->user()?->id,
            'campaign_type' => 'update_mqtt_config',
            'total_items' => count($validated['device_ids']),
            'processed_items' => 0,
            'failed_items' => 0,
            'status' => 'pending',
            'payload' => [
                'device_ids' => $validated['device_ids'],
                'mqtt_config' => $validated['mqtt_config'],
            ],
        ]);

        BulkDeviceCampaignJob::dispatch($campaign->id);

        return response()->json([
            'campaign_id' => $campaign->id,
            'message' => 'Fleet bulk MQTT parameter update campaign queued.',
            'data' => $campaign,
        ], 202);
    }

    protected function authorizeDeviceAction(Request $request, string $ability, Device $device): bool
    {
        $user = $request->user();
        if (! $user) {
            return $this->canAccessTenantOrg($request, $device->organization_id, true);
        }

        return Gate::forUser($user)->allows($ability, $device);
    }

    protected function canAccessAllDevices(Request $request, array $deviceIds): bool
    {
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId === null) {
            return true;
        }

        return ! Device::query()
            ->whereIn('id', $deviceIds)
            ->whereNotNull('organization_id')
            ->where('organization_id', '!=', $tenantOrgId)
            ->exists();
    }

    protected function forbiddenResponse(string $message = 'Unauthorized access to device outside your organization.'): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], 403);
    }
}
