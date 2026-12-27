<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOvertimeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Services\AttendanceProcessingService;
use App\Services\NotificationService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OvertimeRequestController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(private readonly AttendanceProcessingService $attendanceService) {}

    public function index(Request $request): JsonResponse
    {
        $query = OvertimeRequest::with([
            'employee:id,organization_id,department_id,employee_code,first_name,last_name',
            'employee.department:id,name',
            'shift:id,name,code',
            'approver:id,name',
            'canceller:id,name',
        ]);

        $this->scopeRelationToTenant($query, $request);

        $user = $request->user();
        if ($user) {
            $canManageAll = $user->hasRole(['super-admin', 'admin', 'hr-manager'])
                || $user->hasPermission('attendance.manage');

            if (! $canManageAll) {
                if ($user->hasPermission('attendance.approve')) {
                    $managerEmpId = $user->employee?->id;
                    if ($managerEmpId) {
                        $subIds = Employee::where('reporting_manager_id', $managerEmpId)->pluck('id')->all();
                        $query->whereIn('employee_id', array_values(array_unique(array_merge($subIds, [$managerEmpId]))));
                    } else {
                        $query->whereRaw('1 = 0');
                    }
                } else {
                    $query->where('employee_id', $user->employee?->id);
                }
            }
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 15);

        return ApiResponse::success($query->orderByDesc('work_date')->orderByDesc('id')->paginate($perPage));
    }

    public function store(StoreOvertimeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        $canManageAll = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('attendance.manage'));
        $targetEmpId = $validated['employee_id'] ?? $user?->employee?->id;

        if (! $targetEmpId) {
            return ApiResponse::error('Employee ID is required.', 422);
        }

        if (! $canManageAll && $user) {
            $userEmp = $user->employee;
            if (! $userEmp || (int) $targetEmpId !== (int) $userEmp->id) {
                return ApiResponse::error('You cannot submit overtime requests for other employees.', 403);
            }
            $employee = $userEmp;
        } else {
            $employee = Employee::findOrFail((int) $targetEmpId);
            if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
                return ApiResponse::error('Unauthorized access to employee outside your organization.', 403);
            }
        }

        $workDateStr = Carbon::parse($validated['work_date'])->toDateString();
        $ot = OvertimeRequest::create([
            'employee_id' => $employee->id,
            'work_date' => $workDateStr,
            'shift_id' => $validated['shift_id'] ?? $employee->shift_id,
            'requested_minutes' => (int) $validated['requested_minutes'],
            'reason' => trim($validated['reason']),
            'status' => 'pending',
        ]);

        $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'hr-manager'],
            'New Overtime Request',
            "{$empName} requested {$ot->requested_minutes}m overtime for {$workDateStr}.",
            'info',
            'attendance',
            '#attendance',
            ['overtime_request_id' => $ot->id, 'employee_id' => $employee->id]
        );

        return ApiResponse::created($ot->load(['employee', 'shift']), 'Overtime request submitted successfully.');
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $ot = OvertimeRequest::with('employee')->findOrFail($id);

        $auth = Gate::forUser($request->user())->inspect('approve', $ot);
        if ($auth->denied()) {
            return ApiResponse::error($auth->message() ?: 'Unauthorized.', 403);
        }

        if ($ot->status !== 'pending') {
            return ApiResponse::error("Cannot approve overtime request with status '{$ot->status}'.", 422);
        }

        $workDateStr = $ot->work_date instanceof Carbon ? $ot->work_date->toDateString() : Carbon::parse($ot->work_date)->toDateString();
        if ($ot->employee) {
            $this->attendanceService->assertDateNotLockedForEmployee($ot->employee, $workDateStr);
        }

        $validated = $request->validate([
            'approved_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ]);

        $approvedMin = array_key_exists('approved_minutes', $validated) && $validated['approved_minutes'] !== null
            ? (int) $validated['approved_minutes']
            : (int) $ot->requested_minutes;

        $ot->update([
            'status' => 'approved',
            'approved_minutes' => $approvedMin,
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
        ]);

        if ($ot->employee && AttendanceRecord::where('employee_id', $ot->employee_id)->whereDate('date', $workDateStr)->exists()) {
            $this->attendanceService->recalculateDailyAttendance($ot->employee, $workDateStr);
        }

        return ApiResponse::success($ot->fresh(['employee', 'shift', 'approver']), 'Overtime request approved.');
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $ot = OvertimeRequest::with('employee')->findOrFail($id);

        $auth = Gate::forUser($request->user())->inspect('reject', $ot);
        if ($auth->denied()) {
            return ApiResponse::error($auth->message() ?: 'Unauthorized.', 403);
        }

        if ($ot->status !== 'pending') {
            return ApiResponse::error("Cannot reject overtime request with status '{$ot->status}'.", 422);
        }

        $rawReason = $request->input('rejection_reason') ?? $request->input('remarks') ?? $request->input('reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Rejected by manager';

        $ot->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'approved_by' => $request->user()?->id,
        ]);

        return ApiResponse::success($ot->fresh(['employee', 'shift']), 'Overtime request rejected.');
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $ot = OvertimeRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $ot->employee?->organization_id)) {
            return ApiResponse::error('Unauthorized access to overtime request outside your organization.', 403);
        }

        if (! in_array($ot->status, ['pending', 'approved'], true)) {
            $auth = Gate::forUser($request->user())->inspect('cancel', $ot);
            if ($auth->denied()) {
                return ApiResponse::error($auth->message() ?: 'Unauthorized.', 403);
            }

            return ApiResponse::error("Cannot cancel overtime request with status '{$ot->status}'.", 422);
        }

        $auth = Gate::forUser($request->user())->inspect('cancel', $ot);
        if ($auth->denied()) {
            return ApiResponse::error($auth->message() ?: 'Unauthorized.', 403);
        }

        $user = $request->user();

        $workDateStr = $ot->work_date instanceof Carbon
            ? $ot->work_date->toDateString()
            : Carbon::parse($ot->work_date)->toDateString();

        if ($ot->employee) {
            $this->attendanceService->assertDateNotLockedForEmployee($ot->employee, $workDateStr);
        }

        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:1000'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $rawReason = $validated['cancellation_reason'] ?? $validated['reason'] ?? null;
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Cancelled by user';
        $wasApproved = $ot->status === 'approved';

        $ot->update([
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
            'cancelled_by' => $user?->id,
            'cancelled_at' => now(),
        ]);

        if ($wasApproved && $ot->employee && AttendanceRecord::where('employee_id', $ot->employee_id)->whereDate('date', $workDateStr)->exists()) {
            $this->attendanceService->recalculateDailyAttendance($ot->employee, $workDateStr);
        }

        return ApiResponse::success($ot->fresh(['employee', 'shift', 'approver', 'canceller']), 'Overtime request cancelled.');
    }
}
