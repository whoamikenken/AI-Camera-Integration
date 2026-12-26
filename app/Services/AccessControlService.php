<?php

namespace App\Services;

use App\Jobs\SyncDevicePersonnelJob;
use App\Models\AccessGroup;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Personnel;
use App\Models\SyncTask;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AccessControlService
{
    /**
     * Resolve all authorized edge devices for a personnel member.
     *
     * Fallback behavior:
     * - If no access groups exist in the system (AccessGroup::count() === 0), returns all active devices (unsegmented fallback).
     * - If access groups exist, resolves direct group memberships and departmental memberships for active groups only.
     * - If the personnel member has no matching active groups (or all groups are inactive), returns an empty collection.
     */
    public function getAuthorizedDevicesForPersonnel(Personnel $personnel): Collection
    {
        if (!Schema::hasTable('access_groups') || AccessGroup::count() === 0) {
            return Device::where('is_active', true)->get();
        }

        // 1. Direct active access group memberships
        $directGroupIds = $personnel->accessGroups()
            ->where('access_groups.is_active', true)
            ->pluck('access_groups.id');

        // 2. Departmental active access group memberships
        $deptGroupIds = collect();
        $employee = $personnel->relationLoaded('employee') ? $personnel->employee : $personnel->employee()->first();
        if ($employee && $employee->department_id) {
            $department = $employee->relationLoaded('department') ? $employee->department : Department::find($employee->department_id);
            if ($department) {
                $deptIds = collect([$department->id]);
                if (method_exists($department, 'getAncestors')) {
                    $deptIds = $deptIds->merge($department->getAncestors()->pluck('id'));
                }

                $deptGroupIds = DB::table('access_group_department')
                    ->join('access_groups', 'access_groups.id', '=', 'access_group_department.access_group_id')
                    ->whereIn('access_group_department.department_id', $deptIds)
                    ->where('access_groups.is_active', true)
                    ->pluck('access_groups.id');
            }
        }

        $allGroupIds = $directGroupIds->merge($deptGroupIds)->unique();

        if ($allGroupIds->isEmpty()) {
            return collect();
        }

        $deviceIds = DB::table('access_group_device')
            ->whereIn('access_group_id', $allGroupIds)
            ->pluck('device_id')
            ->unique();

        if ($deviceIds->isEmpty()) {
            return collect();
        }

        return Device::where('is_active', true)
            ->whereIn('id', $deviceIds)
            ->get();
    }

    /**
     * Perf Task 7.3: Batch-resolve authorized active devices for a collection of Personnel in O(1) SQL queries.
     *
     * @param Collection<int, Personnel> $personnelRecords
     * @return array{devices: Collection<int, Device>, personnel_device_map: array<int, array<int, int>>}
     */
    public function resolveAuthorizedDevicesBatch(Collection $personnelRecords): array
    {
        $activeDevices = Device::where('is_active', true)->get()->keyBy('id');

        if ($personnelRecords->isEmpty() || $activeDevices->isEmpty()) {
            return [
                'devices' => $activeDevices,
                'personnel_device_map' => [],
            ];
        }

        if (!Schema::hasTable('access_groups') || AccessGroup::count() === 0) {
            $allDeviceIds = $activeDevices->keys()->all();
            $map = [];
            foreach ($personnelRecords as $person) {
                $map[$person->id] = $allDeviceIds;
            }
            return [
                'devices' => $activeDevices,
                'personnel_device_map' => $map,
            ];
        }

        $personnelIds = $personnelRecords->pluck('id')->all();

        // Pre-load employees & department hierarchy once (works with any Illuminate\Support\Collection)
        $empByPersonnel = Schema::hasTable('employees')
            ? Employee::whereIn('personnel_id', $personnelIds)
                ->get(['id', 'personnel_id', 'department_id'])
                ->keyBy('personnel_id')
            : collect();
        $deptParents = Schema::hasTable('departments')
            ? Department::all(['id', 'parent_id'])->pluck('parent_id', 'id')->all()
            : [];

        $getDeptAncestors = function (int $deptId) use ($deptParents): array {
            $ids = [];
            $visited = [];
            $curr = $deptId;
            while ($curr && !isset($visited[$curr])) {
                $visited[$curr] = true;
                $ids[] = $curr;
                $curr = $deptParents[$curr] ?? null;
            }
            return $ids;
        };

        // Active group -> active device IDs
        $activeGroupIds = AccessGroup::where('is_active', true)->pluck('id')->all();
        if (empty($activeGroupIds)) {
            return [
                'devices' => $activeDevices,
                'personnel_device_map' => array_fill_keys($personnelIds, []),
            ];
        }

        $groupDeviceRows = DB::table('access_group_device')
            ->whereIn('access_group_id', $activeGroupIds)
            ->get(['access_group_id', 'device_id']);

        $groupDevicesMap = [];
        foreach ($groupDeviceRows as $row) {
            if ($activeDevices->has((int) $row->device_id)) {
                $groupDevicesMap[(int) $row->access_group_id][] = (int) $row->device_id;
            }
        }

        // Direct personnel -> active group IDs
        $directRows = DB::table('access_group_personnel')
            ->whereIn('personnel_id', $personnelIds)
            ->whereIn('access_group_id', $activeGroupIds)
            ->get(['personnel_id', 'access_group_id']);

        $personnelDirectGroups = [];
        foreach ($directRows as $row) {
            $personnelDirectGroups[(int) $row->personnel_id][] = (int) $row->access_group_id;
        }

        // Department -> active group IDs
        $deptGroupRows = DB::table('access_group_department')
            ->whereIn('access_group_id', $activeGroupIds)
            ->get(['department_id', 'access_group_id']);

        $deptGroupsMap = [];
        foreach ($deptGroupRows as $row) {
            $deptGroupsMap[(int) $row->department_id][] = (int) $row->access_group_id;
        }

        $personnelDeviceMap = [];
        foreach ($personnelRecords as $person) {
            $groupIds = $personnelDirectGroups[$person->id] ?? [];
            $deptId = $empByPersonnel->get($person->id)?->department_id;
            if ($deptId) {
                foreach ($getDeptAncestors((int) $deptId) as $ancId) {
                    if (!empty($deptGroupsMap[$ancId])) {
                        $groupIds = array_merge($groupIds, $deptGroupsMap[$ancId]);
                    }
                }
            }

            $deviceIdSet = [];
            foreach (array_unique($groupIds) as $gId) {
                foreach ($groupDevicesMap[$gId] ?? [] as $devId) {
                    $deviceIdSet[$devId] = true;
                }
            }
            $personnelDeviceMap[$person->id] = array_keys($deviceIdSet);
        }

        return [
            'devices' => $activeDevices,
            'personnel_device_map' => $personnelDeviceMap,
        ];
    }

    /**
     * Resolve all authorized personnel members for a specific access group.
     * Includes direct personnel and departmental personnel.
     */
    public function getAuthorizedPersonnelForGroup(AccessGroup $group): Collection
    {
        $directPersonnel = $group->personnel()->get();

        $deptIds = $group->departments()->pluck('departments.id');
        $deptPersonnel = collect();
        if ($deptIds->isNotEmpty()) {
            $allDeptIds = collect($deptIds);
            foreach ($group->departments as $dept) {
                if (method_exists($dept, 'getDescendantIds')) {
                    $allDeptIds = $allDeptIds->merge($dept->getDescendantIds());
                }
            }
            $allDeptIds = $allDeptIds->unique();

            $deptPersonnel = Personnel::whereHas('employee', function ($q) use ($allDeptIds) {
                $q->whereIn('department_id', $allDeptIds);
            })->get();
        }

        return $directPersonnel->merge($deptPersonnel)->unique('id')->values();
    }

    /**
     * Dispatches synchronization of all authorized personnel to all active devices in the group,
     * and dispatches DELETE revocations for previously synced personnel no longer authorized on those devices.
     */
    public function syncZone(AccessGroup $group): array
    {
        $devices = $group->devices()->where('is_active', true)->get();
        $personnel = $group->is_active ? $this->getAuthorizedPersonnelForGroup($group) : collect();

        $dispatched = 0;
        foreach ($devices as $device) {
            foreach ($personnel as $person) {
                SyncDevicePersonnelJob::dispatch(
                    $device->id,
                    $person->id,
                    'ADD',
                    $person->customize_id,
                    null,
                    $person->name
                );
                $dispatched++;
            }
        }

        // Revoke any previously synced personnel on these devices who are no longer authorized by any active group
        if ($devices->isNotEmpty()) {
            $deviceSerials = $devices->pluck('device_id')->all();
            $deviceBySerial = $devices->keyBy('device_id');

            $latestTaskIds = SyncTask::whereIn('device_id', $deviceSerials)
                ->whereNotNull('personnel_id')
                ->groupBy('device_id', 'personnel_id')
                ->selectRaw('MAX(id)');

            $staleTasks = SyncTask::whereIn('id', $latestTaskIds)
                ->whereIn('action', ['ADD', 'EDIT'])
                ->where('status', 'COMPLETED')
                ->get();

            if ($staleTasks->isNotEmpty()) {
                $candidatePersonnel = Personnel::whereIn('id', $staleTasks->pluck('personnel_id')->unique()->all())->get();
                $batchResolved = $this->resolveAuthorizedDevicesBatch($candidatePersonnel);
                $candidateById = $candidatePersonnel->keyBy('id');

                foreach ($staleTasks as $staleTask) {
                    $device = $deviceBySerial->get($staleTask->device_id);
                    $person = $candidateById->get($staleTask->personnel_id);
                    if (!$device || !$person) {
                        continue;
                    }

                    $allowedDeviceIds = $batchResolved['personnel_device_map'][$person->id] ?? [];
                    if (!in_array($device->id, $allowedDeviceIds, true)) {
                        SyncDevicePersonnelJob::dispatch(
                            $device->id,
                            $person->id,
                            'DELETE',
                            $person->customize_id,
                            null,
                            $person->name
                        );
                        $dispatched++;
                    }
                }
            }
        }

        return [
            'devices_count' => $devices->count(),
            'personnel_count' => $personnel->count(),
            'dispatched_jobs' => $dispatched,
        ];
    }
}
