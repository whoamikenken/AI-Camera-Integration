<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitRegularizationRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\RegularizationRequest;
use App\Services\AttendanceProcessingService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RegularizationController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(
        protected AttendanceProcessingService $attendanceService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = RegularizationRequest::with(['employee.department', 'approver']);

        $this->scopeRelationToTenant($query, $request);

        $user = $request->user();
        if ($user) {
            $canManageAll = $user->hasRole(['super-admin', 'admin', 'hr-manager'])
                || $user->hasPermission('attendance.manage');

            if (! $canManageAll) {
                if ($user->hasPermission('attendance.approve')) {
                    $managerEmpId = $user->employee?->id;
                    if ($managerEmpId) {
                        $subordinateIds = Employee::where('reporting_manager_id', $managerEmpId)->pluck('id')->all();
                        if (! empty($subordinateIds)) {
                            $query->whereIn('employee_id', array_values(array_unique(array_merge($subordinateIds, [$managerEmpId]))));
                        }
                    }
                } else {
                    $query->where('employee_id', $user->employee?->id);
                }
            }
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->query('employee_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 15);

        return response()->json($query->orderBy('created_at', 'desc')->paginate($perPage));
    }

    public function store(SubmitRegularizationRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        $canManageAttendance = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('attendance.manage'));

        if (! $canManageAttendance && $user) {
            $userEmployee = $user->employee;
            if (! $userEmployee) {
                return response()->json([
                    'message' => 'User is not associated with an active employee record.',
                ], 403);
            }
            if ((int) $validated['employee_id'] !== (int) $userEmployee->id) {
                return response()->json([
                    'message' => 'You cannot submit regularization requests for other employees.',
                ], 403);
            }
            $employee = $userEmployee;
        } else {
            $employee = Employee::find($validated['employee_id']);
            if ($employee && ! $this->canAccessTenantOrg($request, $employee->organization_id)) {
                return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
            }
        }

        $tz = $employee
            ? $this->attendanceService->resolveEmployeeTimezone($employee)
            : config('app.timezone', 'Asia/Manila');
        $appTz = config('app.timezone', 'Asia/Manila');

        $dateObj = Carbon::parse($validated['date'], $tz)->startOfDay();
        if ($dateObj->isFuture()) {
            throw ValidationException::withMessages([
                'date' => ['Attendance regularization cannot be requested for future dates.'],
            ]);
        }

        if (! $employee) {
            $employee = Employee::findOrFail($validated['employee_id']);
        }

        $dateStr = $dateObj->toDateString();
        if ($this->hasApprovedFullDayLeave($employee->id, $dateStr)) {
            return response()->json([
                'message' => "Cannot submit attendance regularization on {$dateStr} because an approved full-day leave exists.",
            ], 422);
        }

        $requestedIn = ! empty($validated['requested_in']) ? Carbon::parse($validated['requested_in'], $tz) : null;
        $requestedOut = ! empty($validated['requested_out']) ? Carbon::parse($validated['requested_out'], $tz) : null;

        if ($requestedIn && $requestedOut && $requestedOut->lte($requestedIn)) {
            $requestedOut = $requestedOut->copy()->addDay();
        }

        $regularization = RegularizationRequest::create([
            'employee_id' => $employee->id,
            'date' => $dateStr,
            'requested_in' => $requestedIn?->copy()->setTimezone($appTz),
            'requested_out' => $requestedOut?->copy()->setTimezone($appTz),
            'reason' => $validated['reason'],
            'status' => 'pending',
        ]);

        $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
        \App\Services\NotificationService::notifyRoles(
            ['super-admin', 'admin', 'hr-manager'],
            'New Attendance Regularization',
            "{$empName} requested attendance regularization for {$dateStr}.",
            'info',
            'regularization',
            '#attendance',
            ['regularization_request_id' => $regularization->id, 'employee_id' => $employee->id]
        );

        return response()->json([
            'message' => 'Regularization request submitted successfully.',
            'data' => $regularization->load('employee'),
        ], 201);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $regularization = RegularizationRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $regularization->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to regularization outside your organization.'], 403);
        }

        if ($regularization->employee && $regularization->employee->user_id && (int) $regularization->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-approval of regularization requests is forbidden.',
            ], 403);
        }

        if ($regularization->status !== 'pending') {
            return response()->json([
                'message' => "Cannot approve regularization with status '{$regularization->status}'.",
            ], 422);
        }

        $employee = $regularization->employee;
        $dateStr = $regularization->date instanceof Carbon
            ? $regularization->date->toDateString()
            : Carbon::parse($regularization->date)->toDateString();

        if ($this->hasApprovedFullDayLeave($employee->id, $dateStr)) {
            return response()->json([
                'message' => "Cannot approve attendance regularization on {$dateStr} because an approved full-day leave exists.",
            ], 422);
        }

        $this->attendanceService->assertDateNotLockedForEmployee($employee, $dateStr);

        $reqIn = $regularization->requested_in ? Carbon::parse($regularization->requested_in) : null;
        $reqOut = $regularization->requested_out ? Carbon::parse($regularization->requested_out) : null;
        if ($reqIn && $reqOut && $reqOut->lte($reqIn)) {
            $reqOut = $reqOut->copy()->addDay();
        }

        // Process corrected punches
        if ($reqIn) {
            $this->attendanceService->processPunch(
                employee: $employee,
                punchTime: $reqIn,
                direction: 'in',
                source: 'regularized',
                reason: 'Regularized: '.$regularization->reason
            );
        }

        if ($reqOut) {
            $this->attendanceService->processPunch(
                employee: $employee,
                punchTime: $reqOut,
                direction: 'out',
                source: 'regularized',
                reason: 'Regularized: '.$regularization->reason
            );
        }

        $this->attendanceService->recalculateDailyAttendance($employee, $dateStr);

        $regularization->update([
            'status' => 'approved',
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
        ]);

        return response()->json([
            'message' => 'Regularization request approved.',
            'data' => $regularization->fresh(),
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $regularization = RegularizationRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $regularization->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to regularization outside your organization.'], 403);
        }

        if ($regularization->employee && $regularization->employee->user_id && (int) $regularization->employee->user_id === (int) $request->user()?->id) {
            return response()->json([
                'message' => 'Self-rejection of regularization requests is forbidden.',
            ], 403);
        }

        if ($regularization->status !== 'pending') {
            return response()->json([
                'message' => "Cannot reject regularization with status '{$regularization->status}'.",
            ], 422);
        }

        $rawReason = $request->input('remarks') ?? $request->input('reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Rejected by manager';
        $regularization->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'approved_by' => $request->user()?->id,
        ]);

        return response()->json([
            'message' => 'Regularization request rejected.',
            'data' => $regularization,
        ]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $regularization = RegularizationRequest::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $regularization->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to regularization outside your organization.'], 403);
        }

        $user = $request->user();
        $canManageAttendance = $user && ($user->hasRole(['super-admin', 'admin', 'hr-manager']) || $user->hasPermission('attendance.manage'));

        if (! $canManageAttendance && $user) {
            $userEmployee = $user->employee;
            if (! $userEmployee) {
                return response()->json([
                    'message' => 'User is not associated with an active employee record.',
                ], 403);
            }
            if ((int) $regularization->employee_id !== (int) $userEmployee->id) {
                return response()->json([
                    'message' => 'You cannot cancel regularization requests for other employees.',
                ], 403);
            }
        }

        if ($regularization->status !== 'pending') {
            return response()->json([
                'message' => "Cannot cancel regularization with status '{$regularization->status}'.",
            ], 422);
        }

        $rawReason = $request->input('reason') ?? $request->input('cancellation_reason');
        $reason = ! empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Cancelled by user';
        $regularizationService = app(\App\Services\RegularizationService::class);
        $cancelled = $regularizationService->cancelRegularization($regularization, $user, $reason);

        return response()->json([
            'message' => 'Regularization request cancelled successfully.',
            'data' => $cancelled,
        ], 200);
    }

    private function hasApprovedFullDayLeave(int $employeeId, string $dateStr): bool
    {
        $approvedLeaves = LeaveRequest::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->get();

        foreach ($approvedLeaves as $leave) {
            $portion = $leave->day_portion ?? 'full_day';
            if ($portion === 'full_day') {
                return true;
            }
        }

        return false;
    }
}
