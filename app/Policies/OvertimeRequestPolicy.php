<?php

namespace App\Policies;

use App\Models\OvertimeRequest;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAccess;
use Illuminate\Auth\Access\Response;

class OvertimeRequestPolicy
{
    use ChecksTenantAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission([
            'selfservice.view',
            'attendance.view',
            'attendance.manage',
            'attendance.approve',
        ]);
    }

    public function view(User $user, OvertimeRequest $overtimeRequest): bool
    {
        if (! $this->canAccessOrganization($user, $overtimeRequest->employee?->organization_id)) {
            return false;
        }

        if ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('attendance.manage')) {
            return true;
        }

        $userEmployee = $user->employee;
        if (! $userEmployee) {
            return false;
        }

        if ((int) $overtimeRequest->employee_id === (int) $userEmployee->id) {
            return true;
        }

        return $user->hasPermission('attendance.approve')
            && $overtimeRequest->employee
            && (int) $overtimeRequest->employee->reporting_manager_id === (int) $userEmployee->id;
    }

    public function approve(User $user, OvertimeRequest $overtimeRequest): Response
    {
        if (! $this->canAccessOrganization($user, $overtimeRequest->employee?->organization_id)) {
            return Response::deny('Unauthorized access to overtime request outside your organization.');
        }

        if ($overtimeRequest->employee && $overtimeRequest->employee->user_id && (int) $overtimeRequest->employee->user_id === (int) $user->id) {
            return Response::deny('Self-approval of overtime requests is forbidden.');
        }

        if (! $user->hasPermission(['attendance.approve', 'attendance.manage'])) {
            return Response::deny('You do not have permission to approve overtime requests.');
        }

        return Response::allow();
    }

    public function reject(User $user, OvertimeRequest $overtimeRequest): Response
    {
        if (! $this->canAccessOrganization($user, $overtimeRequest->employee?->organization_id)) {
            return Response::deny('Unauthorized access to overtime request outside your organization.');
        }

        if ($overtimeRequest->employee && $overtimeRequest->employee->user_id && (int) $overtimeRequest->employee->user_id === (int) $user->id) {
            return Response::deny('Self-rejection of overtime requests is forbidden.');
        }

        if (! $user->hasPermission(['attendance.approve', 'attendance.manage'])) {
            return Response::deny('You do not have permission to reject overtime requests.');
        }

        return Response::allow();
    }

    public function cancel(User $user, OvertimeRequest $overtimeRequest): Response
    {
        if (! $this->canAccessOrganization($user, $overtimeRequest->employee?->organization_id)) {
            return Response::deny('Unauthorized access to overtime request outside your organization.');
        }

        $canManageAll = $user->hasRole(['super-admin', 'admin', 'hr-manager'])
            || $user->hasPermission('attendance.manage');
        $canApprove = $user->hasPermission('attendance.approve');
        $userEmployee = $user->employee;
        $isOwner = $userEmployee && (int) $overtimeRequest->employee_id === (int) $userEmployee->id;
        $isSubordinateManager = $canApprove
            && $userEmployee
            && $overtimeRequest->employee
            && (int) $overtimeRequest->employee->reporting_manager_id === (int) $userEmployee->id;

        if (! $canManageAll && ! $isSubordinateManager && ! $isOwner) {
            return Response::deny('You cannot cancel overtime requests for other employees.');
        }

        if ($overtimeRequest->status === 'approved' && ! $canManageAll && ! $isSubordinateManager) {
            return Response::deny('Only HR or managers can cancel an approved overtime request.');
        }

        return Response::allow();
    }
}
