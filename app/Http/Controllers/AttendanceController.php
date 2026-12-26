<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAttendancePunchRequest;
use App\Jobs\DailyAttendanceFinalizerJob;
use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\AttendanceProcessingService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(
        protected AttendanceProcessingService $attendanceService
    ) {}

    /**
     * Daily attendance roster & status overview.
     */
    public function daily(Request $request): JsonResponse
    {
        $rawDate = (string) $request->query('date', Carbon::today()->toDateString());
        $date = $rawDate;
        $validDate = true;
        try {
            $date = Carbon::parse($rawDate)->toDateString();
        } catch (\Throwable) {
            $validDate = false;
        }

        $query = AttendanceRecord::with(['employee.department', 'employee.designation', 'employee.location', 'shift']);
        if ($validDate) {
            $query->where('date', $date);
        } else {
            $query->whereRaw('1 = 0');
        }

        $this->scopeRelationToTenant($query, $request);

        if ($request->filled('department_id')) {
            $query->whereHas('employee', fn($q) => $q->where('department_id', $request->query('department_id')));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 50);
        $paginated = $query->paginate($perPage);

        // Count summary metrics via a single SQL conditional aggregation query (SARGable equality predicate)
        $summaryQuery = AttendanceRecord::query();
        if ($validDate) {
            $summaryQuery->where('date', $date);
        } else {
            $summaryQuery->whereRaw('1 = 0');
        }
        $this->scopeRelationToTenant($summaryQuery, $request);
        if ($request->filled('department_id')) {
            $summaryQuery->whereHas('employee', fn($q) => $q->where('department_id', $request->query('department_id')));
        }

        $summaryRecord = $summaryQuery->selectRaw("
            COUNT(*) as total,
            COUNT(CASE WHEN status IN ('present', 'late', 'early_out', 'late_and_early_out') THEN 1 END) as present,
            COUNT(CASE WHEN status IN ('late', 'late_and_early_out') THEN 1 END) as late,
            COUNT(CASE WHEN status IN ('early_out', 'late_and_early_out') THEN 1 END) as early_out,
            COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent,
            COUNT(CASE WHEN status = 'half_day' THEN 1 END) as half_day,
            COUNT(CASE WHEN status = 'on_leave' THEN 1 END) as on_leave,
            COUNT(CASE WHEN status = 'holiday' THEN 1 END) as holiday
        ")->first();

        $summary = [
            'total' => (int) $summaryRecord->total,
            'present' => (int) $summaryRecord->present,
            'late' => (int) $summaryRecord->late,
            'early_out' => (int) $summaryRecord->early_out,
            'absent' => (int) $summaryRecord->absent,
            'half_day' => (int) $summaryRecord->half_day,
            'on_leave' => (int) $summaryRecord->on_leave,
            'holiday' => (int) $summaryRecord->holiday,
        ];

        return response()->json([
            'date' => $date,
            'summary' => $summary,
            'records' => $paginated,
            'data' => $paginated->items(),
        ]);
    }

    /**
     * Paginated historical attendance records.
     */
    public function records(Request $request): JsonResponse
    {
        $query = AttendanceRecord::with(['employee.department', 'employee.designation', 'shift']);
        $this->scopeRelationToTenant($query, $request);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->query('employee_id'));
        }

        if ($request->filled('from_date')) {
            $query->where('date', '>=', $request->query('from_date'));
        }

        if ($request->filled('to_date')) {
            $query->where('date', '<=', $request->query('to_date'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 20);
        return response()->json($query->orderBy('date', 'desc')->paginate($perPage));
    }

    /**
     * List raw biometric and manual punches.
     */
    public function punches(Request $request): JsonResponse
    {
        $query = AttendancePunch::with(['employee', 'device', 'accessLog']);
        $this->scopeRelationToTenant($query, $request);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->query('employee_id'));
        }

        if ($request->filled('date')) {
            try {
                $date = Carbon::parse($request->query('date'));
                $query->whereBetween('punch_time', [$date->copy()->startOfDay(), $date->copy()->endOfDay()]);
            } catch (\Throwable) {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('direction')) {
            $query->where('direction', $request->query('direction'));
        }

        $perPage = (int) $request->query('per_page', 30);
        return response()->json($query->orderBy('punch_time', 'desc')->paginate($perPage));
    }

    /**
     * HR manual punch entry.
     */
    public function manualEntry(StoreAttendancePunchRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $employee = Employee::findOrFail($validated['employee_id']);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $tz = $this->attendanceService->resolveEmployeeTimezone($employee);
        $workDateStr = $this->attendanceService->resolveWorkDate(
            $employee,
            Carbon::parse($validated['punch_time'], $tz)
        )->toDateString();
        $this->attendanceService->assertDateNotLockedForEmployee($employee, $workDateStr);

        $punch = $this->attendanceService->processPunch(
            employee: $employee,
            punchTime: $validated['punch_time'],
            direction: $validated['direction'],
            source: 'manual',
            reason: $validated['reason']
        );

        return response()->json([
            'message' => 'Attendance punch recorded successfully.',
            'data' => $punch,
        ], 200);
    }

    /**
     * HR attendance status/hours override.
     */
    public function override(Request $request, int $id): JsonResponse
    {
        $record = AttendanceRecord::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $record->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to attendance record outside your organization.'], 403);
        }

        if ($record->employee) {
            $dateStr = $record->date instanceof Carbon ? $record->date->toDateString() : Carbon::parse($record->date)->toDateString();
            $this->attendanceService->assertDateNotLockedForEmployee($record->employee, $dateStr);
        }

        $validated = $request->validate([
            'status' => 'sometimes|required|string|in:present,absent,late,early_out,late_and_early_out,half_day,on_leave,holiday,weekend,rest_day,incomplete',
            'total_work_hours' => 'nullable|numeric|min:0',
            'overtime_hours' => 'nullable|numeric|min:0',
            'is_late' => 'nullable|boolean',
            'late_minutes' => 'nullable|integer|min:0',
            'is_early_out' => 'nullable|boolean',
            'early_out_minutes' => 'nullable|integer|min:0',
            'remarks' => 'required|string|max:500',
        ]);

        $validated['source'] = 'manual';
        if (array_key_exists('total_work_hours', $validated) && $validated['total_work_hours'] !== null) {
            $validated['worked_minutes'] = (int) round((float) $validated['total_work_hours'] * 60);
        }
        if (array_key_exists('overtime_hours', $validated) && $validated['overtime_hours'] !== null) {
            $otMinutes = (int) round((float) $validated['overtime_hours'] * 60);
            $validated['overtime_minutes'] = $otMinutes;
            $validated['approved_overtime_minutes'] = $otMinutes;
        }
        if (isset($validated['status']) && $validated['status'] !== 'incomplete') {
            $validated['is_anomaly'] = false;
            $validated['anomaly_type'] = null;
        }
        $record->update($validated);

        return response()->json([
            'message' => 'Attendance record overridden successfully.',
            'data' => $record->fresh(),
        ]);
    }

    /**
     * Trigger daily attendance finalization.
     */
    public function finalizeDaily(Request $request): JsonResponse
    {
        $date = $request->input('date', Carbon::today()->toDateString());
        DailyAttendanceFinalizerJob::dispatch(Carbon::parse($date));

        return response()->json([
            'message' => "Daily attendance finalization job dispatched for {$date}.",
        ]);
    }
}
