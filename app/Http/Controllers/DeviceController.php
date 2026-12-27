<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDeviceRequest;
use App\Http\Requests\UpdateDeviceRequest;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\StrangerSnap;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class DeviceController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        // Perf Task 8.4: Eliminate correlated withCount(['accessLogs', 'strangerSnaps']) subqueries
        // by reading cached fleet-wide GROUP BY device_id aggregates.
        $query = Device::query()->orderBy('id', 'desc');
        $this->scopeQueryToTenantOrGlobal($query, $request);

        $fleetCounts = Cache::remember('device_fleet_counts', 30, function () {
            $accessCounts = AccessLog::query()
                ->selectRaw('device_id, COUNT(*) as cnt')
                ->groupBy('device_id')
                ->pluck('cnt', 'device_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $strangerCounts = StrangerSnap::query()
                ->selectRaw('device_id, COUNT(*) as cnt')
                ->groupBy('device_id')
                ->pluck('cnt', 'device_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            return [
                'access_logs' => $accessCounts,
                'stranger_snaps' => $strangerCounts,
            ];
        });

        $transform = function (Device $device) use ($fleetCounts): array {
            $accessLogsCount = (int) ($fleetCounts['access_logs'][$device->device_id] ?? 0);
            $strangerSnapsCount = (int) ($fleetCounts['stranger_snaps'][$device->device_id] ?? 0);

            if (! Cache::has("device_counts:{$device->device_id}")) {
                Cache::put("device_counts:{$device->device_id}", [
                    'access_logs_count' => $accessLogsCount,
                    'stranger_snaps_count' => $strangerSnapsCount,
                ], 30);
            }

            return [
                'id' => $device->id,
                'device_id' => $device->device_id,
                'name' => $device->name,
                'organization_id' => $device->organization_id,
                'scheme' => $device->scheme ?: 'http',
                'protocol_mode' => $device->protocol_mode ?: 'mqtt',
                'ip_address' => $device->ip_address,
                'port' => $device->port,
                'endpoint_url' => $device->endpoint_url,
                'username' => $device->username,
                'device_type' => $device->device_type,
                'device_role' => $device->device_role,
                'mqtt_topic' => $device->mqtt_topic,
                'is_active' => $device->is_active,
                'is_online' => $device->is_online,
                'last_heartbeat_at' => $device->last_heartbeat_at ? $device->last_heartbeat_at->toIso8601String() : null,
                'access_logs_count' => $accessLogsCount,
                'stranger_snaps_count' => $strangerSnapsCount,
                'created_at' => $device->created_at->toIso8601String(),
            ];
        };

        if ($request->has('page') || $request->has('per_page')) {
            $perPage = min(max((int) $request->input('per_page', 50), 1), 200);
            $paginated = $query->paginate($perPage);
            $paginated->setCollection($paginated->getCollection()->map($transform));

            return response()->json($paginated);
        }

        $devices = $query->get()->map($transform);

        return response()->json($devices);
    }

    public function store(StoreDeviceRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json([
                    'message' => 'Unauthorized to create a device for another organization.',
                ], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        $rawEndpoint = $validated['endpoint'] ?? $validated['endpoint_url'] ?? $validated['ip_address'] ?? '127.0.0.1';
        $ip = trim(preg_replace('#^https?://#i', '', $rawEndpoint), '/');
        $ip = explode(':', $ip)[0];

        $scheme = $validated['scheme'] ?? 'https';
        $protocolMode = $validated['protocol_mode'] ?? ($scheme === 'wan_http' ? 'wan_http' : 'mqtt');

        $deviceData = array_merge([
            'username' => 'admin',
            'password' => 'admin',
            'device_type' => 0,
            'is_active' => true,
        ], $validated, [
            'scheme' => $scheme,
            'protocol_mode' => $protocolMode,
            'ip_address' => $ip,
            'port' => $validated['port'] ?? 1883,
        ]);

        $device = Device::create($deviceData);

        return response()->json($device, 201);
    }

    public function show(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'view', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        $counts = Cache::remember("device_counts:{$device->device_id}", 30, function () use ($device) {
            return [
                'access_logs_count' => $device->accessLogs()->count(),
                'stranger_snaps_count' => $device->strangerSnaps()->count(),
            ];
        });

        return response()->json(array_merge($device->toArray(), [
            'endpoint_url' => $device->endpoint_url,
            'is_online' => $device->is_online,
            'access_logs_count' => $counts['access_logs_count'],
            'stranger_snaps_count' => $counts['stranger_snaps_count'],
        ]));
    }

    public function update(UpdateDeviceRequest $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'update', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id && array_key_exists('organization_id', $validated)) {
            if ($validated['organization_id'] !== null && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json([
                    'message' => 'Unauthorized to reassign a device to another organization.',
                ], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        $rawEndpoint = $validated['endpoint'] ?? $validated['endpoint_url'] ?? $validated['ip_address'] ?? $device->ip_address;
        $ip = trim(preg_replace('#^https?://#i', '', $rawEndpoint), '/');
        $ip = explode(':', $ip)[0];

        $updateData = array_merge($validated, [
            'ip_address' => $ip,
        ]);

        if (($validated['scheme'] ?? null) === 'wan_http' && empty($validated['protocol_mode'])) {
            $updateData['protocol_mode'] = 'wan_http';
        }

        $device->update($updateData);

        return response()->json($device);
    }

    public function destroy(Request $request, Device $device): JsonResponse
    {
        if (! $this->authorizeDeviceAction($request, 'delete', $device)) {
            return response()->json([
                'message' => 'Unauthorized access to device outside your organization.',
            ], 403);
        }

        $device->delete();

        return response()->json(['message' => 'Device deleted successfully']);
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
