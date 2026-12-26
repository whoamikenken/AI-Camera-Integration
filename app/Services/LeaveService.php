<?php

namespace App\Services;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    /**
     * Calculate deductible working days between start and end date.
     * Excludes employee rest days and applicable public/company holidays.
     */
    public function calculateRequestedDays(
        Carbon|string $startDate,
        Carbon|string $endDate,
        ?Employee $employee = null,
        string $dayPortion = 'full_day'
    ): float {
        $start = is_string($startDate) ? Carbon::parse($startDate)->startOfDay() : $startDate->copy()->startOfDay();
        $end = is_string($endDate) ? Carbon::parse($endDate)->startOfDay() : $endDate->copy()->startOfDay();

        if ($end->lessThan($start)) {
            return 0.0;
        }

        $assignments = null;
        if ($employee) {
            $assignments = $employee->shiftAssignments()
                ->whereDate('effective_from', '<=', $end->toDateString())
                ->where(function ($q) use ($start) {
                    $q->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $start->toDateString());
                })
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->get();
        }

        $holidayQuery = Holiday::query();
        if ($employee && $employee->organization_id) {
            $orgId = $employee->organization_id;
            $holidayQuery->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)
                    ->orWhereNull('organization_id');
            });
        }
        $holidays = $holidayQuery->get();

        $period = CarbonPeriod::create($start, $end);
        $days = 0.0;

        foreach ($period as $date) {
            $isRestDay = $employee
                ? $employee->isRestDay($date, $assignments)
                : $date->isWeekend();

            if ($isRestDay) {
                continue;
            }

            $isHoliday = false;
            foreach ($holidays as $holiday) {
                if (! $holiday->isHolidayOn($date)) {
                    continue;
                }
                if ($employee && ! $holiday->appliesToEmployee($employee)) {
                    continue;
                }
                $isHoliday = true;
                break;
            }

            if ($isHoliday) {
                continue;
            }

            $days += 1.0;
        }

        if (in_array($dayPortion, ['first_half', 'second_half'], true) && $start->isSameDay($end) && $days >= 1.0) {
            return 0.5;
        }

        return $days;
    }

    /**
     * Allocate leave days to an employee for a year.
     */
    public function allocateBalance(Employee $employee, int $leaveTypeId, int $year, float $allocatedDays): LeaveBalance
    {
        if ($allocatedDays < 0) {
            throw ValidationException::withMessages([
                'allocated' => ['Allocated days cannot be negative.'],
            ]);
        }

        return LeaveBalance::updateOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveTypeId,
                'year' => $year,
            ],
            [
                'allocated' => $allocatedDays,
            ]
        );
    }

    /**
     * Submit a new leave request.
     */
    public function submitLeaveRequest(
        Employee $employee,
        int $leaveTypeId,
        Carbon|string $startDate,
        Carbon|string $endDate,
        ?string $reason = null,
        string $dayPortion = 'full_day'
    ): LeaveRequest {
        $start = is_string($startDate) ? Carbon::parse($startDate)->startOfDay() : $startDate->copy()->startOfDay();
        $end = is_string($endDate) ? Carbon::parse($endDate)->startOfDay() : $endDate->copy()->startOfDay();
        $year = $start->year;

        if (in_array($dayPortion, ['first_half', 'second_half'], true) && ! $start->isSameDay($end)) {
            throw ValidationException::withMessages([
                'day_portion' => ['Half-day leave is only supported for single-day requests.'],
            ]);
        }

        $totalDays = $this->calculateRequestedDays($start, $end, $employee, $dayPortion);
        if ($totalDays <= 0) {
            throw ValidationException::withMessages([
                'days' => ['No working days found in the selected date range (rest days and holidays are excluded).'],
            ]);
        }

        LeaveType::findOrFail($leaveTypeId);

        $balance = LeaveBalance::firstOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveTypeId,
                'year' => $year,
            ],
            [
                'allocated' => 5.0,
                'used' => 0.0,
                'pending' => 0.0,
                'carried_over' => 0.0,
            ]
        );

        if ($totalDays > $balance->available) {
            throw ValidationException::withMessages([
                'days' => ["Insufficient leave balance. Requested: {$totalDays} days, Available: {$balance->available} days."],
            ]);
        }

        return DB::transaction(function () use ($employee, $leaveTypeId, $start, $end, $totalDays, $reason, $dayPortion, $balance) {
            $payload = [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'total_days' => $totalDays,
                'reason' => $reason,
                'status' => 'pending',
            ];

            if (Schema::hasColumn('leave_requests', 'day_portion')) {
                $payload['day_portion'] = $dayPortion;
            }

            $leaveRequest = LeaveRequest::create($payload);

            $balance->increment('pending', $totalDays);

            return $leaveRequest;
        });
    }

    /**
     * Helper to create leave request from array data.
     */
    public function createRequest(Employee $employee, array $data): LeaveRequest
    {
        return $this->submitLeaveRequest(
            $employee,
            (int) $data['leave_type_id'],
            $data['start_date'],
            $data['end_date'],
            $data['reason'] ?? null,
            $data['day_portion'] ?? 'full_day'
        );
    }

    /**
     * Helper to approve request by user id or user instance.
     */
    public function approveRequest(LeaveRequest $request, int|User|null $approver = null, ?string $remarks = null): LeaveRequest
    {
        $user = is_numeric($approver) ? User::find($approver) : $approver;

        return $this->approveLeaveRequest($request, $user, $remarks);
    }

    /**
     * Approve a pending leave request.
     */
    public function approveLeaveRequest(LeaveRequest $request, ?User $approver = null, ?string $remarks = null): LeaveRequest
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ["Cannot approve leave request with status '{$request->status}'."],
            ]);
        }

        $employee = $request->employee ?? Employee::find($request->employee_id);
        $start = Carbon::parse($request->start_date)->startOfDay();
        $end = Carbon::parse($request->end_date)->startOfDay();
        if ($employee) {
            $attendanceService = app(AttendanceProcessingService::class);
            foreach (CarbonPeriod::create($start, $end) as $date) {
                $attendanceService->assertDateNotLockedForEmployee($employee, $date->format('Y-m-d'));
            }
        }

        return DB::transaction(function () use ($request, $approver, $remarks) {
            $year = Carbon::parse($request->start_date)->year;
            $balance = LeaveBalance::where('employee_id', $request->employee_id)
                ->where('leave_type_id', $request->leave_type_id)
                ->where('year', $year)
                ->first();

            if ($balance) {
                $balance->pending = max(0.0, $balance->pending - $request->total_days);
                $balance->used += $request->total_days;
                $balance->save();
            }

            $request->update([
                'status' => 'approved',
                'approved_by' => $approver?->id,
                'approved_at' => now(),
            ]);

            $employee = $request->employee ?? Employee::find($request->employee_id);
            $start = Carbon::parse($request->start_date)->startOfDay();
            $end = Carbon::parse($request->end_date)->startOfDay();

            $assignments = $employee
                ? $employee->shiftAssignments()
                    ->whereDate('effective_from', '<=', $end->toDateString())
                    ->where(function ($q) use ($start) {
                        $q->whereNull('effective_to')
                            ->orWhereDate('effective_to', '>=', $start->toDateString());
                    })
                    ->orderBy('effective_from', 'desc')
                    ->orderBy('id', 'desc')
                    ->get()
                : collect();

            $attendanceService = app(AttendanceProcessingService::class);
            $dayPortion = $request->day_portion ?? 'full_day';
            $isHalfDay = in_array($dayPortion, ['first_half', 'second_half'], true);

            $leaveLabel = 'Approved leave: '.($request->leaveType?->name ?? 'Leave');
            if ($isHalfDay) {
                $leaveLabel .= " ({$dayPortion})";
            }
            if ($remarks && trim($remarks) !== '') {
                $leaveLabel .= ' — '.trim($remarks);
            }

            // Update attendance records for the requested working date range
            $period = CarbonPeriod::create($start, $end);
            foreach ($period as $date) {
                $isRestDay = $employee
                    ? $employee->isRestDay($date, $assignments)
                    : $date->isWeekend();

                if ($isRestDay || $attendanceService->isHoliday($date, $employee)) {
                    continue;
                }

                AttendanceRecord::updateOrCreate(
                    [
                        'employee_id' => $request->employee_id,
                        'date' => $date->format('Y-m-d'),
                    ],
                    [
                        'status' => $isHalfDay ? 'half_day' : 'on_leave',
                        'remarks' => $leaveLabel,
                        'source' => 'auto',
                    ]
                );
            }

            return $request->fresh();
        });
    }

    /**
     * Reject a pending leave request.
     */
    public function rejectLeaveRequest(LeaveRequest $request, ?string $reason = null, ?User $approver = null): LeaveRequest
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ["Cannot reject leave request with status '{$request->status}'."],
            ]);
        }

        return DB::transaction(function () use ($request, $reason, $approver) {
            $year = Carbon::parse($request->start_date)->year;
            $balance = LeaveBalance::where('employee_id', $request->employee_id)
                ->where('leave_type_id', $request->leave_type_id)
                ->where('year', $year)
                ->first();

            if ($balance) {
                $balance->pending = max(0.0, $balance->pending - $request->total_days);
                $balance->save();
            }

            $request->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by' => $approver?->id,
            ]);

            return $request->fresh();
        });
    }

    /**
     * Process year-end annual carry forward capping at max allowed days.
     */
    public function processYearEndCarryForward(int $fromYear, int $toYear): void
    {
        $balances = LeaveBalance::with('leaveType')
            ->where('year', $fromYear)
            ->get();

        foreach ($balances as $balance) {
            $leaveType = $balance->leaveType;
            if (! $leaveType || ! $leaveType->is_carry_forward) {
                continue;
            }

            $unused = max(0.0, ($balance->allocated + $balance->carried_over) - $balance->used);
            $maxAllowed = (float) $leaveType->max_carry_forward_days;
            $carriedOver = min($unused, $maxAllowed);

            LeaveBalance::updateOrCreate(
                [
                    'employee_id' => $balance->employee_id,
                    'leave_type_id' => $balance->leave_type_id,
                    'year' => $toYear,
                ],
                [
                    'allocated' => $leaveType->max_days_per_year,
                    'carried_over' => $carriedOver,
                ]
            );
        }
    }

    /**
     * Cancel an existing leave request (pending or approved).
     * Restores balances atomically and reverts affected daily attendance records.
     */
    public function cancelLeaveRequest(
        LeaveRequest $request,
        ?User $user = null,
        ?string $reason = null
    ): LeaveRequest {
        if (! in_array($request->status, ['pending', 'approved'])) {
            throw ValidationException::withMessages([
                'status' => ["Cannot cancel leave request with status '{$request->status}'."],
            ]);
        }

        if ($request->status === 'approved') {
            $employee = $request->employee ?? Employee::find($request->employee_id);
            if ($employee) {
                $attendanceService = app(AttendanceProcessingService::class);
                foreach (CarbonPeriod::create(Carbon::parse($request->start_date), Carbon::parse($request->end_date)) as $date) {
                    $attendanceService->assertDateNotLockedForEmployee($employee, $date->format('Y-m-d'));
                }
            }
        }

        return DB::transaction(function () use ($request, $user, $reason) {
            $previousStatus = $request->status;
            $totalDays = (float) $request->total_days;
            $year = Carbon::parse($request->start_date)->year;

            // 1. Lock and update LeaveBalance
            $balance = LeaveBalance::where('employee_id', $request->employee_id)
                ->where('leave_type_id', $request->leave_type_id)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($balance) {
                if ($previousStatus === 'pending') {
                    $balance->pending = max(0.0, (float) $balance->pending - $totalDays);
                } elseif ($previousStatus === 'approved') {
                    $balance->used = max(0.0, (float) $balance->used - $totalDays);
                }
                $balance->save();
            }

            // 2. Update LeaveRequest status
            $cancellationReason = ! empty(trim((string) ($reason ?? ''))) ? trim((string) $reason) : 'Cancelled by user';
            $request->update([
                'status' => 'cancelled',
                'cancellation_reason' => $cancellationReason,
                'cancelled_by' => $user?->id,
                'cancelled_at' => now(),
            ]);

            // 3. Rollback AttendanceRecords if previously approved
            if ($previousStatus === 'approved') {
                $employee = $request->employee ?? Employee::find($request->employee_id);
                if ($employee) {
                    $period = CarbonPeriod::create(
                        Carbon::parse($request->start_date),
                        Carbon::parse($request->end_date)
                    );

                    $attendanceService = app(AttendanceProcessingService::class);

                    foreach ($period as $date) {
                        $dateStr = $date->format('Y-m-d');
                        $isFuture = $date->copy()->startOfDay()->isFuture();
                        $record = AttendanceRecord::where('employee_id', $employee->id)->whereDate('date', $dateStr)->first();
                        $hasPunches = AttendancePunch::where('employee_id', $employee->id)
                            ->whereBetween('punch_time', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
                            ->exists();

                        if ($isFuture && ! $hasPunches) {
                            if ($record && in_array($record->status, ['on_leave', 'half_day'], true)) {
                                $record->delete();
                            }
                        } else {
                            if ($record && in_array($record->status, ['on_leave', 'half_day'], true)) {
                                $record->update(['remarks' => null]);
                            }
                            $attendanceService->processDay($employee, $dateStr);
                        }
                    }
                }
            }

            return $request->fresh();
        });
    }
}
