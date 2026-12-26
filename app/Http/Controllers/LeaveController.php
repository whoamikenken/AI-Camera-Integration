<?php

namespace App\Http\Controllers;

use App\Http\Requests\CancelLeaveRequest;
use App\Http\Requests\ReviewLeaveRequest;
use App\Http\Requests\StoreLeaveTypeRequest;
use App\Http\Requests\SubmitLeaveRequest;
use App\Http\Requests\UpdateLeaveTypeRequest;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\LeaveService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(
        protected LeaveService $leaveService
    ) {}

    // =========================================================================
    // Leave Types
    // =========================================================================

    public function listLeaveTypes(Request $request): JsonResponse
    {
        $query = LeaveType::with('organization');
        $this->scopeQueryToTenantOrGlobal($query, $request);

        return response()->json($query->orderBy('name')->get());
    }

    public function storeLeaveType(StoreLeaveTypeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to create leave types in another organization.'], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        $leaveType = LeaveType::create($validated);

        return response()->json([
            'message' => 'Leave type created successfully.',
            'data' => $leaveType,
        ], 201);
    }

    public function showLeaveType(Request $request, int $id): JsonResponse
    {
        $leaveType = LeaveType::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $leaveType->organization_id, true)) {
            return response()->json(['message' => 'Unauthorized access to leave type outside your organization.'], 403);
        }

        return response()->json(['data' => $leaveType]);
    }

    public function updateLeaveType(UpdateLeaveTypeRequest $request, int $id): JsonResponse
    {
        $leaveType = LeaveType::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $leaveType->organization_id)) {
            return response()->json(['message' => 'Unauthorized to update leave type outside your organization.'], 403);
        }

        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (array_key_exists('organization_id', $validated) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json(['message' => 'Unauthorized to move leave type to another organization.'], 403);
            }
            unset($validated['organization_id']);
        }

        $leaveType->update($validated);

        return response()->json([
            'message' => 'Leave type updated successfully.',
            'data' => $leaveType,
        ]);
    }

    public function destroyLeaveType(Request $request, int $id): JsonResponse
    {
        $leaveType = LeaveType::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $leaveType->organization_id)) {
            return response()->json(['message' => 'Unauthorized to delete leave type outside your organization.'], 403);
        }

        $leaveType->delete();

        return response()->json(['message' => 'Leave type deleted successfully.']);
    }

    // =========================================================================
    // Leave Balances
    // =========================================================================

    public function listBalances(Request $request): JsonResponse
    {
        $query = LeaveBalance::with([
            'employee:id,first_name,last_name,employee_code,organization_id,department_id',
            'leaveType:id,name,code',
        ])->select([
            'id', 'employee_id', 'leave_type_id', 'year',
            'allocated', 'used', 'pending', 'carried_over',
            'created_at', 'updated_at',
        ]);

        $this->scopeRelationToTenant($query, $request);
        $this->applyEmployeeVisibilityScope($query, $request, 'leaves.manage', 'leaves.approve');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->query('employee_id'));
        }

        if ($request->filled('year')) {
            $query->where('year', $request->query('year'));
        }

        $perPage = (int) $request->query('per_page', 50);

        return response()->json($query->paginate($perPage));
    }

    public function allocateBalance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'leave_type_id' => 'required|integer|exists:leave_types,id',
            'year' => 'required|integer|min:2000',
            'allocated' => 'required|numeric|min:0',
        ]);

        $employee = Employee::findOrFail($validated['employee_id']);
        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $leaveType = LeaveType::findOrFail($validated['leave_type_id']);
        if (! $this->canAccessTenantOrg($request, $leaveType->organization_id, true)) {
            return response()->json(['message' => 'Unauthorized access to leave type outside your organization.'], 403);
        }

        $balance = $this->leaveService->allocateBalance(
            employee: $employee,
            leaveTypeId: $leaveType->id,
            year: (int) $validated['year'],
            allocatedDays: (float) $validated['allocated']
        );

        return response()->json([
            'message' => 'Leave balance allocated successfully.',
            'data' => $balance->load(['employee', 'leaveType']),
        ], 200);
    }

    // =========================================================================
    // Leave Requests
    // =========================================================================

    public function listRequests(Request $request): JsonResponse
    {
        $query = LeaveRequest::with(['employee.department', 'leaveType', 'approver']);

        $this->scopeRelationToTenant($query, $request);
        $this->applyEmployeeVisibilityScope($query, $request, 'leaves.manage', 'leaves.approve');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->query('employee_id'));
        }

        if ($request->filled('leave_type_id')) {
            $query->where('leave_type_id', $request->query('leave_type_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 15);

        return response()->json($query->orderBy('created_at', 'desc')->paginate($perPage));
    }

    public function storeRequest(SubmitLeaveRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        $canManageLeaves = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('leaves.manage'));

        if (! $canManageLeaves && $user) {
            $userEmployee = $user->employee;
            if (! $userEmployee) {
                return response()->json([
                    'message' => 'User is not associated with an active employee record.',
                ], 403);
            }
            if ((int) $validated['employee_id'] !== (int) $userEmployee->id) {
                return response()->json([
                    'message' => 'You cannot submit leave requests for other employees.',
                ], 403);
            }
            $employee = $userEmployee;
        } else {
            $employee = Employee::findOrFail($validated['employee_id']);
            if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
                return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
            }
        }

        $leaveType = LeaveType::findOrFail($validated['leave_type_id']);
        if (! $this->canAccessTenantOrg($request, $leaveType->organization_id, true)) {
            return response()->json(['message' => 'Unauthorized access to leave type outside your organization.'], 403);
        }

        $leaveRequest = $this->leaveService->submitLeaveRequest(
            employee: $employee,
            leaveTypeId: $leaveType->id,
            startDate: $validated['start_date'],
            endDate: $validated['end_date'],
            reason: $validated['reason'] ?? null,
            dayPortion: $validated['day_portion'] ?? 'full_day'
        );

        $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
        \App\Services\NotificationService::notifyRoles(
            ['super-admin', 'admin', 'hr-manager'],
            'New Leave Request Submitted',
            "{$empName} requested {$leaveType->name} ({$validated['start_date']} to {$validated['end_date']}).",
            'info',
            'leave',
            '#leave',
            ['leave_request_id' => $leaveRequest->id, 'employee_id' => $employee->id]
        );

        return response()->json([
            'message' => 'Leave request submitted successfully.',
            'data' => $leaveRequest->load(['employee', 'leaveType']),
        ], 201);
    }

    public function approveRequest(ReviewLeaveRequest $request, int $id): JsonResponse
    {
        $leaveRequest = LeaveRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $leaveRequest->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to leave request outside your organization.'], 403);
        }

        if ($leaveRequest->employee && $leaveRequest->employee->user_id && (int) $leaveRequest->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-approval of leave requests is forbidden.',
            ], 403);
        }

        if ($leaveRequest->status !== 'pending') {
            return response()->json([
                'message' => "Cannot approve leave request with status '{$leaveRequest->status}'.",
            ], 422);
        }

        $remarks = $request->input('remarks') ?? $request->input('reason');
        $approved = $this->leaveService->approveLeaveRequest($leaveRequest, $request->user(), $remarks);

        return response()->json([
            'message' => 'Leave request approved successfully.',
            'data' => $approved,
        ]);
    }

    public function rejectRequest(ReviewLeaveRequest $request, int $id): JsonResponse
    {
        $leaveRequest = LeaveRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $leaveRequest->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to leave request outside your organization.'], 403);
        }

        if ($leaveRequest->employee && $leaveRequest->employee->user_id && (int) $leaveRequest->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-rejection of leave requests is forbidden.',
            ], 403);
        }

        if ($leaveRequest->status !== 'pending') {
            return response()->json([
                'message' => "Cannot reject leave request with status '{$leaveRequest->status}'.",
            ], 422);
        }

        $rawReason = $request->input('remarks') ?? $request->input('reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Rejected by manager';
        $rejected = $this->leaveService->rejectLeaveRequest($leaveRequest, $reason, $request->user());

        return response()->json([
            'message' => 'Leave request rejected.',
            'data' => $rejected,
        ]);
    }

    public function cancelRequest(CancelLeaveRequest $request, int $id): JsonResponse
    {
        $leaveRequest = LeaveRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $leaveRequest->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to leave request outside your organization.'], 403);
        }

        $user = $request->user();
        $canManageLeaves = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('leaves.manage'));

        if (! $canManageLeaves && $user) {
            $userEmployee = $user->employee;
            if (! $userEmployee) {
                return response()->json([
                    'message' => 'User is not associated with an active employee record.',
                ], 403);
            }
            if ((int) $leaveRequest->employee_id !== (int) $userEmployee->id) {
                return response()->json([
                    'message' => 'You cannot cancel leave requests for other employees.',
                ], 403);
            }
        }

        if (! in_array($leaveRequest->status, ['pending', 'approved'])) {
            return response()->json([
                'message' => "Cannot cancel leave request with status '{$leaveRequest->status}'.",
            ], 422);
        }

        $rawReason = $request->input('reason') ?? $request->input('cancellation_reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Cancelled by user';
        $cancelled = $this->leaveService->cancelLeaveRequest($leaveRequest, $user, $reason);

        return response()->json([
            'message' => 'Leave request cancelled successfully.',
            'data' => $cancelled->fresh(['employee', 'leaveType']),
        ], 200);
    }

    private function applyEmployeeVisibilityScope($query, Request $request, string $managePerm, string $approvePerm): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }

        if ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission($managePerm)) {
            return;
        }

        if ($user->hasPermission($approvePerm)) {
            $managerEmpId = $user->employee?->id;
            if ($managerEmpId) {
                $subordinateIds = Employee::where('reporting_manager_id', $managerEmpId)->pluck('id')->all();
                if (! empty($subordinateIds)) {
                    $allowedIds = array_values(array_unique(array_merge($subordinateIds, [$managerEmpId])));
                    $query->whereIn('employee_id', $allowedIds);

                    return;
                }
            }

            // Flat org fallback: manager sees requests within their tenant organization (already scoped above)
            return;
        }

        $query->where('employee_id', $user->employee?->id);
    }
}
