<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccessGroupRequest;
use App\Http\Requests\UpdateAccessGroupRequest;
use App\Jobs\SyncDevicePersonnelJob;
use App\Models\AccessGroup;
use App\Services\AccessControlService;
use App\Services\AccessScheduleEvaluator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccessGroupController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AccessGroup::query()
            ->with(['organization:id,name,code'])
            ->withCount(['devices', 'personnel', 'departments']);

        if ($request->filled('search')) {
            $search = $request->query('search');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                  ->orWhere('code', $like, "%{$search}%")
                  ->orWhere('description', $like, "%{$search}%");
            });
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->query('organization_id'));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return response()->json([
                'success' => true,
                'data' => $query->get(),
            ]);
        }

        return response()->json($query->paginate($request->input('per_page', 15)));
    }

    public function store(StoreAccessGroupRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $group = DB::transaction(function () use ($validated, $request) {
            $grp = AccessGroup::create([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'organization_id' => $validated['organization_id'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if ($request->has('device_ids')) {
                $grp->devices()->sync($request->input('device_ids', []));
            }
            $this->syncPersonnelWithSchedules($grp, $request);
            if ($request->has('department_ids')) {
                $grp->departments()->sync($request->input('department_ids', []));
            }

            return $grp;
        });

        AccessScheduleEvaluator::invalidateCache();

        $group->load(['devices', 'personnel', 'departments', 'organization']);
        $group->loadCount(['devices', 'personnel', 'departments']);

        return response()->json([
            'success' => true,
            'message' => 'Access group created successfully.',
            'data' => $group,
            'id' => $group->id,
        ], 201);
    }

    public function show($id): JsonResponse
    {
        $group = AccessGroup::with(['devices', 'personnel', 'departments', 'organization'])
            ->withCount(['devices', 'personnel', 'departments'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $group,
            'id' => $group->id,
        ]);
    }

    public function update(UpdateAccessGroupRequest $request, $id): JsonResponse
    {
        $group = AccessGroup::findOrFail($id);
        $accessControlService = app(AccessControlService::class);

        $wasActive = (bool) $group->is_active;
        $oldDevices = $group->devices()->where('is_active', true)->get(['devices.id', 'devices.device_id']);
        $oldPersonnel = $wasActive ? $accessControlService->getAuthorizedPersonnelForGroup($group) : collect();
        $oldScheduleMap = DB::table('access_group_personnel')
            ->where('access_group_id', $group->id)
            ->pluck('schedule_rule_id', 'personnel_id')
            ->map(fn ($v) => $v !== null ? (int) $v : null)
            ->all();

        $validated = $request->validated();

        DB::transaction(function () use ($group, $validated, $request) {
            $group->update(collect($validated)->only(['name', 'code', 'description', 'organization_id', 'is_active'])->toArray());

            if ($request->has('device_ids')) {
                $group->devices()->sync($request->input('device_ids', []));
            }
            $this->syncPersonnelWithSchedules($group, $request);
            if ($request->has('department_ids')) {
                $group->departments()->sync($request->input('department_ids', []));
            }
        });

        AccessScheduleEvaluator::invalidateCache();

        $newScheduleMap = DB::table('access_group_personnel')
            ->where('access_group_id', $group->id)
            ->pluck('schedule_rule_id', 'personnel_id')
            ->map(fn ($v) => $v !== null ? (int) $v : null)
            ->all();

        $group->load(['devices', 'personnel', 'departments', 'organization']);
        $group->loadCount(['devices', 'personnel', 'departments']);

        $newDevices = $group->is_active ? $group->devices->where('is_active', true)->values() : collect();
        $newPersonnel = $group->is_active ? $accessControlService->getAuthorizedPersonnelForGroup($group) : collect();

        $oldPairs = [];
        foreach ($oldDevices as $dev) {
            foreach ($oldPersonnel as $pers) {
                $oldPairs["{$dev->id}:{$pers->id}"] = [$dev, $pers];
            }
        }

        $newPairs = [];
        foreach ($newDevices as $dev) {
            foreach ($newPersonnel as $pers) {
                $newPairs["{$dev->id}:{$pers->id}"] = [$dev, $pers];
            }
        }

        $affectedPersonnel = $oldPersonnel->merge($newPersonnel)->unique('id')->values();
        if ($affectedPersonnel->isNotEmpty()) {
            $batchResolved = $accessControlService->resolveAuthorizedDevicesBatch($affectedPersonnel);

            foreach ($oldPairs as $key => [$dev, $pers]) {
                if (!isset($newPairs[$key])) {
                    $allowedDeviceIds = $batchResolved['personnel_device_map'][$pers->id] ?? [];
                    if (!in_array($dev->id, $allowedDeviceIds, true)) {
                        SyncDevicePersonnelJob::dispatch(
                            $dev->id,
                            $pers->id,
                            'DELETE',
                            $pers->customize_id,
                            null,
                            $pers->name
                        );
                    }
                }
            }
        }

        foreach ($newPairs as $key => [$dev, $pers]) {
            if (!isset($oldPairs[$key])) {
                SyncDevicePersonnelJob::dispatch(
                    $dev->id,
                    $pers->id,
                    'ADD',
                    $pers->customize_id,
                    null,
                    $pers->name
                );
            } elseif (($oldScheduleMap[$pers->id] ?? null) !== ($newScheduleMap[$pers->id] ?? null)) {
                SyncDevicePersonnelJob::dispatch(
                    $dev->id,
                    $pers->id,
                    'EDIT',
                    $pers->customize_id,
                    null,
                    $pers->name
                );
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Access group updated successfully.',
            'data' => $group,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $group = AccessGroup::findOrFail($id);
        $accessControlService = app(AccessControlService::class);

        $wasActive = (bool) $group->is_active;
        $oldDevices = $group->devices()->where('is_active', true)->get(['devices.id', 'devices.device_id']);
        $oldPersonnel = $wasActive ? $accessControlService->getAuthorizedPersonnelForGroup($group) : collect();

        DB::transaction(function () use ($group) {
            $group->devices()->detach();
            $group->personnel()->detach();
            $group->departments()->detach();
            $group->delete();
        });

        AccessScheduleEvaluator::invalidateCache();

        if ($oldDevices->isNotEmpty() && $oldPersonnel->isNotEmpty()) {
            $hasRemainingGroups = AccessGroup::where('is_active', true)->exists();
            $batchResolved = $hasRemainingGroups
                ? $accessControlService->resolveAuthorizedDevicesBatch($oldPersonnel)
                : ['personnel_device_map' => []];

            foreach ($oldDevices as $dev) {
                foreach ($oldPersonnel as $pers) {
                    $allowedDeviceIds = $batchResolved['personnel_device_map'][$pers->id] ?? [];
                    if (!in_array($dev->id, $allowedDeviceIds, true)) {
                        SyncDevicePersonnelJob::dispatch(
                            $dev->id,
                            $pers->id,
                            'DELETE',
                            $pers->customize_id,
                            null,
                            $pers->name
                        );
                    }
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Access group deleted successfully.',
        ]);
    }

    public function syncNow(Request $request, $id, ?AccessControlService $accessControlService = null): JsonResponse
    {
        $group = AccessGroup::with(['devices', 'personnel', 'departments'])->findOrFail($id);

        $service = $accessControlService ?? app(AccessControlService::class);
        $result = $service->syncZone($group);

        return response()->json([
            'success' => true,
            'message' => "Zone synchronization dispatched for {$result['devices_count']} device(s) and {$result['personnel_count']} personnel member(s).",
            'devices_count' => $result['devices_count'],
            'personnel_count' => $result['personnel_count'],
            'dispatched_count' => $result['dispatched_jobs'],
        ], 200);
    }

    protected function syncPersonnelWithSchedules(AccessGroup $group, Request $request): void
    {
        if ($request->has('personnel_assignments')) {
            $syncData = [];
            foreach ($request->input('personnel_assignments', []) as $assignment) {
                if (! is_array($assignment) || empty($assignment['personnel_id'])) {
                    continue;
                }
                $ruleId = $assignment['schedule_rule_id'] ?? null;
                $syncData[(int) $assignment['personnel_id']] = [
                    'schedule_rule_id' => $ruleId ? (int) $ruleId : null,
                ];
            }
            $group->personnel()->sync($syncData);
            return;
        }

        if ($request->has('personnel_ids')) {
            $schedules = $request->input('personnel_schedules', []);
            if (! is_array($schedules)) {
                $schedules = [];
            }
            $defaultRuleId = $request->filled('schedule_rule_id')
                ? (int) $request->input('schedule_rule_id')
                : null;

            $syncData = [];
            foreach ($request->input('personnel_ids', []) as $pid) {
                $intPid = (int) $pid;
                if (array_key_exists($intPid, $schedules) || array_key_exists((string) $intPid, $schedules)) {
                    $rawRuleId = $schedules[$intPid] ?? $schedules[(string) $intPid] ?? null;
                    $ruleId = $rawRuleId ? (int) $rawRuleId : null;
                } else {
                    $ruleId = $defaultRuleId;
                }
                $syncData[$intPid] = ['schedule_rule_id' => $ruleId];
            }
            $group->personnel()->sync($syncData);
        }
    }
}
