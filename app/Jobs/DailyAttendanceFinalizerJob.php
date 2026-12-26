<?php

namespace App\Jobs;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveRequest;
use App\Services\AttendanceProcessingService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;

class DailyAttendanceFinalizerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public Carbon $date;

    public function __construct(Carbon|string|null $date = null)
    {
        if ($date instanceof Carbon) {
            $this->date = $date->copy()->startOfDay();
        } elseif (is_string($date)) {
            $this->date = Carbon::parse($date)->startOfDay();
        } else {
            $this->date = Carbon::today();
        }
    }

    public function handle(AttendanceProcessingService $service): void
    {
        $dateStr = $this->date->toDateString();
        $hasWorkDayType = Schema::hasColumn('attendance_records', 'work_day_type');
        $hasLockCol = Schema::hasColumn('attendance_records', 'locked_by_payroll_run_id');

        // 1. Pre-load existing attendance records for $dateStr
        $selectCols = ['id', 'employee_id', 'first_clock_in', 'status'];
        if ($hasLockCol) {
            $selectCols[] = 'locked_by_payroll_run_id';
        }
        $existingRecords = AttendanceRecord::whereDate('date', $dateStr)
            ->get($selectCols)
            ->keyBy('employee_id');

        // 2. Pre-load shift map, active shift assignments, and approved leaves in bulk (Perf Task 7.7)
        $shiftsMap = $service->getCachedShiftsMap();
        $activeShiftByOrg = [];
        foreach ($shiftsMap as $shiftItem) {
            if ($shiftItem->is_active && $shiftItem->organization_id && ! isset($activeShiftByOrg[(int) $shiftItem->organization_id])) {
                $activeShiftByOrg[(int) $shiftItem->organization_id] = $shiftItem->id;
            }
        }
        $globalActiveShiftId = $shiftsMap->first(fn ($s) => $s->is_active && $s->organization_id === null)?->id;

        $assignmentsByEmp = EmployeeShiftAssignment::whereDate('effective_from', '<=', $dateStr)
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $dateStr);
            })
            ->orderBy('effective_from', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy('employee_id');

        $leavesByEmp = LeaveRequest::with('leaveType:id,name,is_paid')
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->get()
            ->keyBy('employee_id');

        $punchedEmpIds = AttendancePunch::whereBetween('punch_time', [
            $this->date->copy()->subHours(12),
            $this->date->copy()->endOfDay()->addHours(12),
        ])
            ->distinct()
            ->pluck('employee_id')
            ->flip();

        // 3. Inclusive cohort: active, probation, and mid-period separated staff
        $cohortQuery = Employee::query()
            ->where(function ($q) use ($dateStr) {
                $q->whereIn('employment_status', ['active', 'probation'])
                    ->orWhere(function ($sep) use ($dateStr) {
                        $sep->whereIn('employment_status', ['terminated', 'resigned'])
                            ->whereNotNull('date_of_leaving')
                            ->whereDate('date_of_leaving', '>=', $dateStr);
                    });
            })
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('date_of_joining')
                    ->orWhereDate('date_of_joining', '<=', $dateStr);
            });

        $cohortQuery->chunkById(250, function ($employees) use (
            $service,
            $dateStr,
            $existingRecords,
            $assignmentsByEmp,
            $leavesByEmp,
            $punchedEmpIds,
            $activeShiftByOrg,
            $globalActiveShiftId,
            $hasWorkDayType
        ) {
            $upsertRows = [];
            $now = now();

            foreach ($employees as $employee) {
                $existing = $existingRecords->get($employee->id);

                // Skip employees whose record is locked by a finalized payroll run or already finalized
                if ($existing && (! empty($existing->locked_by_payroll_run_id) || $existing->first_clock_in || $existing->status !== 'present')) {
                    continue;
                }

                // Never mutate dates locked by a FINALIZED/PAID payroll run even if AttendanceRecord did not exist yet
                if ($service->isDateLockedForEmployee($employee, $dateStr)) {
                    continue;
                }

                // If employee actually has candidate punches around this date, run full pairing
                if ($punchedEmpIds->has($employee->id)) {
                    $service->recalculateDailyAttendance($employee, $this->date);
                    continue;
                }

                $empAssignments = $assignmentsByEmp->get($employee->id, collect());
                $latestAssignment = $empAssignments->first();
                $orgFallbackShiftId = $employee->organization_id
                    ? ($activeShiftByOrg[(int) $employee->organization_id] ?? $globalActiveShiftId)
                    : $globalActiveShiftId;
                $effectiveShiftId = $latestAssignment?->shift_id ?? $employee->shift_id ?? $orgFallbackShiftId;

                $isRestDay = $employee->isRestDay($this->date, $empAssignments);
                $holiday = $service->findHoliday($this->date, $employee);
                $isHoliday = $holiday !== null;
                $isPaidHoliday = $isHoliday && (bool) ($holiday['is_paid_if_unworked'] ?? true);
                $approvedLeave = $leavesByEmp->get($employee->id);
                $dayPortion = $approvedLeave?->day_portion ?? 'full_day';

                if ($isPaidHoliday) {
                    $status = 'holiday';
                    $remarks = 'Holiday: '.($holiday['name'] ?? 'Public Holiday');
                } elseif ($approvedLeave && $dayPortion === 'full_day') {
                    $status = 'on_leave';
                    $remarks = 'Approved leave: '.($approvedLeave->leaveType?->name ?? 'Leave');
                } elseif ($approvedLeave && in_array($dayPortion, ['first_half', 'second_half'], true)) {
                    $status = 'half_day';
                    $remarks = 'Approved half-day leave ('.$dayPortion.'): '.($approvedLeave->leaveType?->name ?? 'Leave');
                } elseif ($isRestDay) {
                    $status = 'rest_day';
                    $remarks = 'Scheduled rest day';
                } else {
                    $status = 'absent';
                    $remarks = null;
                }

                $row = [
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
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($hasWorkDayType) {
                    $workDayType = $this->resolveWorkDayType($isRestDay, $holiday);
                    $row['work_day_type'] = $workDayType;
                    $row['worked_minutes'] = 0;
                    $row['undertime_minutes'] = 0;
                    $row['overtime_minutes'] = 0;
                    $row['approved_overtime_minutes'] = 0;
                    $row['night_diff_minutes'] = 0;
                    $row['is_anomaly'] = false;
                    $row['anomaly_type'] = null;
                }

                $upsertRows[] = $row;
            }

            if (! empty($upsertRows)) {
                $updateCols = [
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
                    'updated_at',
                ];
                if ($hasWorkDayType) {
                    array_push(
                        $updateCols,
                        'work_day_type',
                        'worked_minutes',
                        'undertime_minutes',
                        'overtime_minutes',
                        'approved_overtime_minutes',
                        'night_diff_minutes',
                        'is_anomaly',
                        'anomaly_type'
                    );
                }

                AttendanceRecord::upsert($upsertRows, ['employee_id', 'date'], $updateCols);
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $holiday
     */
    private function resolveWorkDayType(bool $isRestDay, ?array $holiday): string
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
