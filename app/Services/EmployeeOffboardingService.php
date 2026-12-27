<?php

namespace App\Services;

use App\Jobs\SyncPersonnelJob;
use App\Models\Employee;
use App\Models\SyncTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmployeeOffboardingService
{
    public const OFFBOARD_STATUSES = ['terminated', 'resigned', 'suspended'];

    /**
     * Atomically offboard an employee:
     * - Updates Employee employment_status and date_of_leaving
     * - Deactivates linked User (is_active = false) and revokes all Sanctum tokens
     * - Detaches all AccessGroup memberships from linked Personnel
     * - Marks linked Personnel as revoked (revoked_at, revocation_reason, person_type = 1)
     * - Dispatches SyncPersonnelJob($personnel, 'DELETE') to remove biometrics from edge cameras
     * - Preserves attendance_punches, attendance_records, payroll_items, and access_logs
     */
    public function offboard(
        Employee $employee,
        string $status = 'terminated',
        ?string $reason = null,
        ?string $dateOfLeaving = null
    ): array {
        $normalizedStatus = in_array($status, self::OFFBOARD_STATUSES, true) ? $status : 'terminated';
        $leavingDate = $dateOfLeaving
            ? Carbon::parse($dateOfLeaving)->toDateString()
            : ($employee->date_of_leaving?->toDateString() ?? now()->toDateString());
        $resolvedReason = $reason !== null && trim($reason) !== ''
            ? trim($reason)
            : "Employee {$normalizedStatus}";

        $userDeactivated = false;
        $tokensRevoked = 0;
        $accessGroupsDetached = 0;
        $personnelRevoked = false;
        $personnelToDelete = null;

        DB::transaction(function () use (
            $employee,
            $normalizedStatus,
            $leavingDate,
            $resolvedReason,
            &$userDeactivated,
            &$tokensRevoked,
            &$accessGroupsDetached,
            &$personnelRevoked,
            &$personnelToDelete
        ) {
            $employee->loadMissing(['user', 'personnel']);

            $previousStatus = $employee->employment_status;

            // 1. Update HR employment status and date of leaving
            $employee->update([
                'employment_status' => $normalizedStatus,
                'date_of_leaving' => $leavingDate,
            ]);

            // 2. Deactivate linked User account and revoke all Sanctum personal access tokens
            if ($employee->user) {
                $tokensRevoked = (int) $employee->user->tokens()->delete();
                if ($employee->user->is_active) {
                    $employee->user->update(['is_active' => false]);
                }
                $userDeactivated = true;
            }

            // 3. Detach AccessGroup memberships and mark Personnel biometric profile revoked
            if ($employee->personnel) {
                $personnel = $employee->personnel;
                $accessGroupsDetached = (int) $personnel->accessGroups()->detach();

                $personnel->update([
                    'revoked_at' => now(),
                    'revocation_reason' => $resolvedReason,
                    'person_type' => 1,
                ]);

                $personnelRevoked = true;
                $personnelToDelete = $personnel;
            }

            // 4. Record structured audit log entry
            AuditService::log(
                'offboard',
                $employee,
                "Offboarded employee {$employee->employee_code} ({$normalizedStatus})",
                ['employment_status' => $previousStatus],
                [
                    'employment_status' => $normalizedStatus,
                    'date_of_leaving' => $leavingDate,
                    'revocation_reason' => $resolvedReason,
                    'user_deactivated' => $userDeactivated,
                    'tokens_revoked' => $tokensRevoked,
                    'access_groups_detached' => $accessGroupsDetached,
                    'personnel_revoked' => $personnelRevoked,
                ],
                $employee->organization_id
            );
        });

        // 5. Dispatch edge camera biometric deletion after DB transaction commits
        $edgeSyncDispatched = false;
        if ($personnelToDelete) {
            SyncPersonnelJob::dispatch($personnelToDelete, 'DELETE');
            $edgeSyncDispatched = true;
        }

        // 6. Notify HR / Admins
        try {
            $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
            NotificationService::notifyRoles(
                ['super-admin', 'admin', 'hr-manager'],
                'Employee Offboarded: ' . ucfirst($normalizedStatus),
                "{$empName} ({$employee->employee_code}) was offboarded. Tokens revoked: {$tokensRevoked}; edge camera biometric deletion dispatched.",
                'warning',
                'personnel',
                '#employees',
                [
                    'employee_id' => $employee->id,
                    'status' => $normalizedStatus,
                    'tokens_revoked' => $tokensRevoked,
                    'access_groups_detached' => $accessGroupsDetached,
                    'edge_sync_dispatched' => $edgeSyncDispatched,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("EmployeeOffboardingService: Failed to send offboarding notification for employee #{$employee->id}: {$e->getMessage()}");
        }

        $syncTasks = $personnelToDelete
            ? SyncTask::with('device:id,device_id,name')
                ->where('personnel_id', $personnelToDelete->id)
                ->where('action', 'DELETE')
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        $freshEmployee = $employee->fresh([
            'personnel',
            'user:id,name,email,is_active',
            'department:id,name',
            'designation:id,name',
            'location:id,name',
            'shift:id,name,shift_start,shift_end',
        ]);

        return [
            'employee' => $freshEmployee,
            'checklist' => [
                'employee_status_updated' => true,
                'employment_status' => $normalizedStatus,
                'date_of_leaving' => $leavingDate,
                'revocation_reason' => $resolvedReason,
                'user_deactivated' => $userDeactivated,
                'tokens_revoked' => $tokensRevoked,
                'access_groups_detached' => $accessGroupsDetached,
                'personnel_revoked' => $personnelRevoked,
                'edge_sync_dispatched' => $edgeSyncDispatched,
                'historical_records_preserved' => true,
                'sync_tasks' => $syncTasks,
            ],
        ];
    }

    /**
     * Cleanly rehire an offboarded employee:
     * - Restores soft-deleted employee if applicable
     * - Updates employment_status to 'active', clears date_of_leaving, optionally updates date_of_joining
     * - Reactivates linked User account (is_active = true)
     * - Clears personnel.revoked_at / revocation_reason and restores person_type = 0 (Whitelist)
     * - Optionally re-attaches AccessGroup memberships
     * - Dispatches SyncPersonnelJob($personnel, 'ADD') to re-provision edge cameras
     */
    public function rehire(
        Employee $employee,
        ?string $dateOfJoining = null,
        ?string $reason = null,
        ?array $accessGroupIds = null
    ): array {
        $userReactivated = false;
        $personnelRestored = false;
        $accessGroupsAttached = 0;
        $personnelToSync = null;

        DB::transaction(function () use (
            $employee,
            $dateOfJoining,
            $reason,
            $accessGroupIds,
            &$userReactivated,
            &$personnelRestored,
            &$accessGroupsAttached,
            &$personnelToSync
        ) {
            if ($employee->trashed()) {
                $employee->restore();
            }

            $employee->loadMissing(['user', 'personnel']);
            $previousStatus = $employee->employment_status;

            $employeeUpdates = [
                'employment_status' => 'active',
                'date_of_leaving' => null,
            ];
            if ($dateOfJoining !== null && trim($dateOfJoining) !== '') {
                $employeeUpdates['date_of_joining'] = Carbon::parse($dateOfJoining)->toDateString();
            }

            $employee->update($employeeUpdates);

            if ($employee->user) {
                if (! $employee->user->is_active) {
                    $employee->user->update(['is_active' => true]);
                }
                $userReactivated = true;
            }

            if ($employee->personnel) {
                $personnel = $employee->personnel;
                $personnel->update([
                    'revoked_at' => null,
                    'revocation_reason' => null,
                    'person_type' => 0,
                ]);

                if (is_array($accessGroupIds) && count($accessGroupIds) > 0) {
                    $cleanIds = array_values(array_unique(array_map('intval', $accessGroupIds)));
                    $personnel->accessGroups()->sync($cleanIds);
                    $accessGroupsAttached = count($cleanIds);
                }

                $personnelRestored = true;
                $personnelToSync = $personnel;
            }

            AuditService::log(
                'rehire',
                $employee,
                "Rehired employee {$employee->employee_code}",
                ['employment_status' => $previousStatus],
                [
                    'employment_status' => 'active',
                    'date_of_joining' => $employee->date_of_joining?->toDateString(),
                    'reason' => $reason,
                    'user_reactivated' => $userReactivated,
                    'personnel_restored' => $personnelRestored,
                    'access_groups_attached' => $accessGroupsAttached,
                ],
                $employee->organization_id
            );
        });

        $edgeSyncDispatched = false;
        if ($personnelToSync) {
            SyncPersonnelJob::dispatch($personnelToSync, 'ADD');
            $edgeSyncDispatched = true;
        }

        try {
            $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
            NotificationService::notifyRoles(
                ['super-admin', 'admin', 'hr-manager'],
                'Employee Rehired',
                "{$empName} ({$employee->employee_code}) has been rehired and biometric access re-provisioning was queued.",
                'info',
                'personnel',
                '#employees',
                [
                    'employee_id' => $employee->id,
                    'edge_sync_dispatched' => $edgeSyncDispatched,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning("EmployeeOffboardingService: Failed to send rehire notification for employee #{$employee->id}: {$e->getMessage()}");
        }

        $freshEmployee = $employee->fresh([
            'personnel',
            'user:id,name,email,is_active',
            'department:id,name',
            'designation:id,name',
            'location:id,name',
            'shift:id,name,shift_start,shift_end',
        ]);

        return [
            'employee' => $freshEmployee,
            'checklist' => [
                'employee_status_updated' => true,
                'employment_status' => 'active',
                'user_reactivated' => $userReactivated,
                'personnel_restored' => $personnelRestored,
                'access_groups_attached' => $accessGroupsAttached,
                'edge_sync_dispatched' => $edgeSyncDispatched,
            ],
        ];
    }
}
