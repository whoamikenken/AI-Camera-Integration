<?php

namespace App\Jobs;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveRequest;
use App\Services\AttendanceProcessingService;
use Carbon\Carbon;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class FinalizeAttendanceChunkJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Carbon $date;

    /**
     * @param  array<int, int>  $employeeIds
     * @param  array<string, mixed>|null  $preloadedContext
     */
    public function __construct(
        Carbon|string $date,
        public array $employeeIds,
        public ?int $organizationId = null,
        public ?array $preloadedContext = null,
    ) {
        $this->date = $date instanceof Carbon
            ? $date->copy()->startOfDay()
            : Carbon::parse($date)->startOfDay();
    }

    public function handle(AttendanceProcessingService $service): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        if (empty($this->employeeIds)) {
            return;
        }

        $dateStr = $this->date->toDateString();
        $dateUpper = DB::getDriverName() === 'sqlite' ? "{$dateStr} 23:59:59" : $dateStr;

        if ($this->preloadedContext !== null) {
            $existingSkipIds = array_flip($this->preloadedContext['existing_skip_ids'] ?? []);
            $lockContext = $this->preloadedContext['lock_context'] ?? [];
            $activeShiftByOrg = $this->preloadedContext['active_shift_by_org'] ?? [];
            $globalActiveShiftId = $this->preloadedContext['global_active_shift_id'] ?? null;
            $punchedEmpIds = array_flip($this->preloadedContext['punched_emp_ids'] ?? []);
            $assignmentsMap = $this->preloadedContext['assignments_by_emp'] ?? [];
            $leavesMap = $this->preloadedContext['leaves_by_emp'] ?? [];
        } else {
            $existingSkipIds = AttendanceRecord::where('date', $dateStr)
                ->whereIn('employee_id', $this->employeeIds)
                ->get(['id', 'employee_id', 'first_clock_in', 'status', 'locked_by_payroll_run_id'])
                ->filter(fn ($record) => ! empty($record->locked_by_payroll_run_id) || $record->first_clock_in || $record->status !== 'present')
                ->pluck('employee_id')
                ->flip()
                ->all();

            $lockContext = $service->preloadDateLockContext($dateStr);

            $shiftsMap = $service->getCachedShiftsMap();
            $activeShiftByOrg = [];
            foreach ($shiftsMap as $shiftItem) {
                if ($shiftItem->is_active && $shiftItem->organization_id && ! isset($activeShiftByOrg[(int) $shiftItem->organization_id])) {
                    $activeShiftByOrg[(int) $shiftItem->organization_id] = $shiftItem->id;
                }
            }
            $globalActiveShiftId = $shiftsMap->first(fn ($s) => $s->is_active && $s->organization_id === null)?->id;

            $assignmentsMap = EmployeeShiftAssignment::whereIn('employee_id', $this->employeeIds)
                ->where('effective_from', '<=', $dateUpper)
                ->where(function ($q) use ($dateStr) {
                    $q->whereNull('effective_to')
                        ->orWhere('effective_to', '>=', $dateStr);
                })
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->get(['id', 'employee_id', 'shift_id', 'effective_from', 'effective_to', 'assigned_days'])
                ->groupBy('employee_id')
                ->map(fn ($items) => $items->map(fn ($a) => [
                    'id' => $a->id,
                    'shift_id' => $a->shift_id,
                    'effective_from' => $a->effective_from instanceof Carbon ? $a->effective_from->toDateString() : (string) $a->effective_from,
                    'effective_to' => $a->effective_to instanceof Carbon ? $a->effective_to->toDateString() : ($a->effective_to !== null ? (string) $a->effective_to : null),
                    'assigned_days' => $a->assigned_days,
                ])->all())
                ->all();

            $leavesMap = LeaveRequest::with('leaveType:id,name,is_paid')
                ->whereIn('employee_id', $this->employeeIds)
                ->where('status', 'approved')
                ->where('start_date', '<=', $dateUpper)
                ->where('end_date', '>=', $dateStr)
                ->get()
                ->keyBy('employee_id')
                ->map(fn ($leave) => [
                    'day_portion' => $leave->day_portion ?? 'full_day',
                    'leave_type_name' => $leave->leaveType?->name ?? 'Leave',
                ])
                ->all();

            $punchedEmpIds = AttendancePunch::whereIn('employee_id', $this->employeeIds)
                ->whereBetween('punch_time', [
                    $this->date->copy()->subHours(12),
                    $this->date->copy()->endOfDay()->addHours(12),
                ])
                ->distinct()
                ->pluck('employee_id')
                ->flip()
                ->all();
        }

        $employees = Employee::whereIn('id', $this->employeeIds)
            ->orderBy('id')
            ->get();

        $upsertRows = [];
        $now = now();

        foreach ($employees as $employee) {
            // Skip employees whose record is locked by a finalized payroll run or already finalized
            if (isset($existingSkipIds[$employee->id])) {
                continue;
            }

            // Never mutate dates locked by a FINALIZED/PAID payroll run (O(1) in-memory check)
            if ($service->isDateLockedForEmployee($employee, $dateStr, $lockContext)) {
                continue;
            }

            // If employee actually has candidate punches around this date, run full pairing
            if (isset($punchedEmpIds[$employee->id])) {
                $service->recalculateDailyAttendance($employee, $this->date);
                continue;
            }

            $empAssignmentRows = $assignmentsMap[$employee->id] ?? [];
            $empAssignments = collect($empAssignmentRows)->map(static fn (array $row): object => (object) $row);
            $latestAssignment = $empAssignments->first();
            $orgFallbackShiftId = $employee->organization_id
                ? ($activeShiftByOrg[(int) $employee->organization_id] ?? $globalActiveShiftId)
                : $globalActiveShiftId;
            $effectiveShiftId = $latestAssignment?->shift_id ?? $employee->shift_id ?? $orgFallbackShiftId;

            $isRestDay = $employee->isRestDay($this->date, $empAssignments);
            $holiday = $service->findHoliday($this->date, $employee);
            $isHoliday = $holiday !== null;
            $isPaidHoliday = $isHoliday && (bool) ($holiday['is_paid_if_unworked'] ?? true);
            $approvedLeave = $leavesMap[$employee->id] ?? null;
            $dayPortion = $approvedLeave['day_portion'] ?? 'full_day';

            if ($isPaidHoliday) {
                $status = 'holiday';
                $remarks = 'Holiday: '.($holiday['name'] ?? 'Public Holiday');
            } elseif ($approvedLeave && $dayPortion === 'full_day') {
                $status = 'on_leave';
                $remarks = 'Approved leave: '.($approvedLeave['leave_type_name'] ?? 'Leave');
            } elseif ($approvedLeave && in_array($dayPortion, ['first_half', 'second_half'], true)) {
                $status = 'half_day';
                $remarks = 'Approved half-day leave ('.$dayPortion.'): '.($approvedLeave['leave_type_name'] ?? 'Leave');
            } elseif ($isRestDay) {
                $status = 'rest_day';
                $remarks = 'Scheduled rest day';
            } else {
                $status = 'absent';
                $remarks = null;
            }

            $workDayType = self::resolveWorkDayType($isRestDay, $holiday);

            $upsertRows[] = [
                'employee_id' => $employee->id,
                'date' => $dateStr,
                'shift_id' => $effectiveShiftId,
                'first_clock_in' => null,
                'last_clock_out' => null,
                'total_work_hours' => 0.0,
                'overtime_hours' => 0.0,
                'status' => $status,
                'is_late' => false,
                'late_minutes' => 0,
                'is_early_out' => false,
                'early_out_minutes' => 0,
                'source' => 'auto',
                'remarks' => $remarks,
                'work_day_type' => $workDayType,
                'worked_minutes' => 0,
                'undertime_minutes' => 0,
                'overtime_minutes' => 0,
                'approved_overtime_minutes' => 0,
                'night_diff_minutes' => 0,
                'is_anomaly' => false,
                'anomaly_type' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($upsertRows)) {
            AttendanceRecord::upsert($upsertRows, ['employee_id', 'date'], [
                'shift_id',
                'first_clock_in',
                'last_clock_out',
                'total_work_hours',
                'overtime_hours',
                'status',
                'is_late',
                'late_minutes',
                'is_early_out',
                'early_out_minutes',
                'source',
                'remarks',
                'work_day_type',
                'worked_minutes',
                'undertime_minutes',
                'overtime_minutes',
                'approved_overtime_minutes',
                'night_diff_minutes',
                'is_anomaly',
                'anomaly_type',
                'updated_at',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $holiday
     */
    public static function resolveWorkDayType(bool $isRestDay, ?array $holiday): string
    {
        if ($holiday) {
            $payrollType = $holiday['payroll_type'] ?? match ($holiday['type'] ?? 'public') {
                'company' => 'company_holiday',
                'optional', 'special', 'special_non_working' => 'special_non_working',
                default => 'regular_holiday',
            };

            if ($isRestDay && $payrollType === 'regular_holiday') {
                return 'rest_day_regular_holiday';
            }
            if ($isRestDay && $payrollType === 'special_non_working') {
                return 'rest_day_special_non_working';
            }

            return $payrollType;
        }

        return $isRestDay ? 'rest_day' : 'regular';
    }
}
