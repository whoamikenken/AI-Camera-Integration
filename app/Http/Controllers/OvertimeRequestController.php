<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Services\AttendanceProcessingService;
use App\Services\NotificationService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json($query->orderByDesc('work_date')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'requested_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $canManageAll = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('attendance.manage'));
        $targetEmpId = $validated['employee_id'] ?? $user?->employee?->id;

        if (! $targetEmpId) {
            return response()->json(['message' => 'Employee ID is required.'], 422);
        }

        if (! $canManageAll && $user) {
            $userEmp = $user->employee;
            if (! $userEmp || (int) $targetEmpId !== (int) $userEmp->id) {
                return response()->json(['message' => 'You cannot submit overtime requests for other employees.'], 403);
            }
            $employee = $userEmp;
        } else {
            $employee = Employee::findOrFail((int) $targetEmpId);
            if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
                return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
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

        return response()->json([
            'success' => true,
            'message' => 'Overtime request submitted successfully.',
            'data' => $ot->load(['employee', 'shift']),
        ], 201);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $ot = OvertimeRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $ot->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to overtime request outside your organization.'], 403);
        }

        if ($ot->employee && $ot->employee->user_id && (int) $ot->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-approval of overtime requests is forbidden.',
            ], 403);
        }

        if ($ot->status !== 'pending') {
            return response()->json([
                'message' => "Cannot approve overtime request with status '{$ot->status}'.",
            ], 422);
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

        return response()->json([
            'success' => true,
            'message' => 'Overtime request approved.',
            'data' => $ot->fresh(['employee', 'shift', 'approver']),
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $ot = OvertimeRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $ot->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to overtime request outside your organization.'], 403);
        }

        if ($ot->employee && $ot->employee->user_id && (int) $ot->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-rejection of overtime requests is forbidden.',
            ], 403);
        }

        if ($ot->status !== 'pending') {
            return response()->json([
                'message' => "Cannot reject overtime request with status '{$ot->status}'.",
            ], 422);
        }

        $rawReason = $request->input('rejection_reason') ?? $request->input('remarks') ?? $request->input('reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Rejected by manager';

        $ot->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'approved_by' => $request->user()?->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Overtime request rejected.',
            'data' => $ot->fresh(['employee', 'shift']),
        ]);
    }
}
