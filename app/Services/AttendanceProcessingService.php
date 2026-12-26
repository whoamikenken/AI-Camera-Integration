<?php

namespace App\Services;

use App\Exceptions\PeriodLockedException;
use App\Models\AccessLog;
use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\EmployeeShiftAssignment;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollGroup;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceProcessingService
{
    private const ALL_SHIFTS_CACHE_KEY = 'all_shifts_map';

    private static ?int $policyListenerDispatcherId = null;

    /**
     * Process an incoming attendance punch.
     */
    public function processPunch(
        Employee $employee,
        Carbon|string $punchTime,
        ?string $direction = null,
        ?Device $device = null,
        ?AccessLog $accessLog = null,
        string $source = 'camera_auto',
        ?string $reason = null
    ): ?AttendancePunch {
        // Idempotency guard on access_log_id retries
        if ($accessLog?->id) {
            $existingByLog = AttendancePunch::where('access_log_id', $accessLog->id)->first();
            if ($existingByLog) {
                return $existingByLog;
            }
        }

        $appTz = config('app.timezone', 'Asia/Manila');
        $tz = $this->resolveEmployeeTimezone($employee);
        $punchTime = is_string($punchTime)
            ? Carbon::parse($punchTime, $tz)->setTimezone($tz)
            : $punchTime->copy()->setTimezone($tz);

        $orgId = $employee->organization_id;

        // 1. Resolve Work Date (considering overnight shifts & rotation disambiguation)
        $workDate = $this->resolveWorkDate($employee, $punchTime, $device);
        $workDateStr = $workDate->toDateString();

        if ($source === 'camera_auto') {
            $lockedRun = $this->isDateLockedForEmployee($employee, $workDateStr);
            if ($lockedRun) {
                $this->recordLateTelemetryAdjustment($employee, $workDateStr, $lockedRun, $punchTime);

                return null;
            }
        }

        // 2. Resolve Direction
        $explicitDirection = $direction && in_array($direction, ['in', 'out'], true) ? $direction : null;
        if (! $explicitDirection && $device) {
            if ($device->device_role === 'entry') {
                $explicitDirection = 'in';
            } elseif ($device->device_role === 'exit') {
                $explicitDirection = 'out';
            }
        }

        $resolvedDirection = $explicitDirection;
        if (! $resolvedDirection) {
            $shift = $this->resolveEffectiveShift($employee, $workDate);
            [$winStart, $winEnd] = $this->getShiftWindowBounds($workDate, $shift, $tz);

            $windowPunches = AttendancePunch::where('employee_id', $employee->id)
                ->whereBetween('punch_time', [
                    $winStart->copy()->setTimezone($appTz),
                    $winEnd->copy()->setTimezone($appTz),
                ])
                ->orderBy('punch_time', 'desc')
                ->get();

            $workDateStr = $workDate->toDateString();
            $lastInWindow = $windowPunches->first(function ($p) use ($employee, $tz, $appTz, $workDateStr) {
                $pTime = $this->parseDbTime($p->punch_time, $tz, $appTz);

                return $this->resolveWorkDate($employee, $pTime)->toDateString() === $workDateStr;
            });

            $resolvedDirection = ($lastInWindow && $lastInWindow->direction === 'in') ? 'out' : 'in';
        }

        // 3. Configurable Debounce & Min Turnaround Check
        $debounceMinutes = (int) (SettingService::get('attendance.punch_debounce_minutes', 3, $orgId) ?? 3);
        $debounceSeconds = max(0, $debounceMinutes * 60);
        $minTurnaroundSeconds = max(0, (int) (SettingService::get('attendance.min_turnaround_seconds', 30, $orgId) ?? 30));

        if ($debounceSeconds > 0) {
            $recentPunch = AttendancePunch::where('employee_id', $employee->id)
                ->whereBetween('punch_time', [
                    $punchTime->copy()->subSeconds($debounceSeconds)->setTimezone($appTz),
                    $punchTime->copy()->addSeconds($debounceSeconds)->setTimezone($appTz),
                ])
                ->orderBy('punch_time', 'desc')
                ->first();

            if ($recentPunch) {
                $recentTime = $this->parseDbTime($recentPunch->punch_time, $tz, $appTz);
                $elapsed = abs($punchTime->getTimestamp() - $recentTime->getTimestamp());
                $isBidirectional = $device?->device_role === 'bidirectional' && ! $explicitDirection;
                $sameDirection = $resolvedDirection === $recentPunch->direction;

                if ($isBidirectional || $sameDirection || $elapsed < $minTurnaroundSeconds) {
                    Log::info("Debounced duplicate punch for employee {$employee->id} at {$punchTime->toDateTimeString()}");

                    return $recentPunch;
                }
            }
        }

        // 4. Create Punch Record
        $punch = AttendancePunch::create([
            'employee_id' => $employee->id,
            'access_log_id' => $accessLog?->id,
            'device_id' => $device?->device_id ?? $accessLog?->device_id,
            'punch_time' => $punchTime->copy()->setTimezone($appTz),
            'direction' => $resolvedDirection,
            'source' => $source,
            'reason' => $reason,
        ]);

        if (! $employee->relationLoaded('personnel') && $employee->personnel_id) {
            $personnel = Cache::remember("personnel_cache:{$employee->personnel_id}", 3600, function () use ($employee) {
                return $employee->personnel;
            });
            if ($personnel) {
                $employee->setRelation('personnel', $personnel);
            }
        }
        $punch->setRelation('employee', $employee);

        // 5. Recalculate Daily Attendance Record
        $record = $this->recalculateDailyAttendance($employee, $workDate);

        try {
            \App\Events\AttendancePunchReceived::dispatch($punch->withoutRelations(), $record);
        } catch (\Throwable $e) {
            Log::warning('Failed to broadcast AttendancePunchReceived: '.$e->getMessage());
        }

        return $punch;
    }

    /**
     * Determine the effective work date for a punch, including overnight & rotation disambiguation.
     */
    public function resolveWorkDate(Employee $employee, Carbon $punchTime, ?Device $device = null): Carbon
    {
        $appTz = config('app.timezone', 'Asia/Manila');
        $tz = $this->resolveEmployeeTimezone($employee);
        $localPunch = $punchTime->copy()->setTimezone($tz);

        $currDay = $localPunch->copy()->startOfDay();
        $prevDay = $currDay->copy()->subDay();

        $shiftPrev = $this->resolveEffectiveShift($employee, $prevDay->toDateString());
        $shiftCurr = $this->resolveEffectiveShift($employee, $currDay->toDateString());

        $preWindowCurr = (int) ($shiftCurr?->pre_shift_window_minutes ?? 240);
        $postCutoffPrev = (int) ($shiftPrev?->post_shift_cutoff_minutes ?? 360);

        if ($shiftPrev && $shiftPrev->isOvernight() && $shiftPrev->shift_end) {
            $prevShiftEnd = Carbon::parse($currDay->toDateString().' '.$shiftPrev->shift_end, $tz);
            $cutoffPrev = $prevShiftEnd->copy()->addMinutes($postCutoffPrev);

            if ($localPunch->betweenIncluded($currDay, $cutoffPrev)) {
                if ($shiftCurr && ! $shiftCurr->isOvernight() && ! $shiftCurr->is_flexible && $shiftCurr->shift_start && $shiftCurr->shift_end) {
                    $currStart = Carbon::parse($currDay->toDateString().' '.$shiftCurr->shift_start, $tz);
                    $currEnd = Carbon::parse($currDay->toDateString().' '.$shiftCurr->shift_end, $tz);
                    $preCurrStart = $currStart->copy()->subMinutes($preWindowCurr);

                    $prevShiftStart = $shiftPrev->shift_start
                        ? Carbon::parse($prevDay->toDateString().' '.$shiftPrev->shift_start, $tz)->subMinutes((int) ($shiftPrev->pre_shift_window_minutes ?? 240))
                        : $prevDay->copy()->startOfDay();

                    $prevHasOut = AttendancePunch::where('employee_id', $employee->id)
                        ->where('direction', 'out')
                        ->where('punch_time', '>=', $prevShiftStart->copy()->setTimezone($appTz))
                        ->where('punch_time', '<', $localPunch->copy()->setTimezone($appTz))
                        ->exists();

                    if (($prevHasOut && $localPunch->gte($preCurrStart))
                        || ($device?->device_role === 'entry' && $localPunch->betweenIncluded($preCurrStart, $currEnd))) {
                        return $currDay;
                    }
                }

                return $prevDay;
            }
        }

        // Standard Day Shift post-midnight overtime exception
        if ($shiftPrev && ! $shiftPrev->isOvernight() && ! $shiftPrev->is_flexible) {
            $postLimit = $currDay->copy()->addMinutes($postCutoffPrev);
            if ($shiftCurr && ! $shiftCurr->is_flexible && $shiftCurr->shift_start) {
                $currStart = Carbon::parse($currDay->toDateString().' '.$shiftCurr->shift_start, $tz);
                $currPreStart = $currStart->copy()->subMinutes($preWindowCurr);
                if ($currPreStart->lt($postLimit)) {
                    $postLimit = $currPreStart;
                }
            }

            if ($localPunch->gte($currDay) && $localPunch->lt($postLimit)) {
                $prevPunches = AttendancePunch::where('employee_id', $employee->id)
                    ->whereBetween('punch_time', [
                        $prevDay->copy()->startOfDay()->setTimezone($appTz),
                        $localPunch->copy()->subSecond()->setTimezone($appTz),
                    ])
                    ->orderBy('punch_time', 'desc')
                    ->get();

                $hasOpenIn = $prevPunches->isNotEmpty() && $prevPunches->first()->direction === 'in';
                if ($hasOpenIn || $device?->device_role === 'exit') {
                    return $prevDay;
                }
            }
        }

        return $currDay;
    }

    /**
     * Resolve effective shift for an employee on a specific date with versioned caching
     * and hydrated Shift map lookup (Perf Task 7.9).
     */
    public function resolveEffectiveShift(Employee $employee, string|Carbon $date): ?Shift
    {
        $dateStr = is_string($date) ? Carbon::parse($date)->toDateString() : $date->toDateString();
        $version = (int) Cache::get("emp_shift_v:{$employee->id}", 0);
        $cacheKey = $version > 0
            ? "emp_shift:{$employee->id}:v{$version}:{$dateStr}"
            : "emp_shift:{$employee->id}:{$dateStr}";

        $shiftId = Cache::remember($cacheKey, 300, function () use ($employee, $dateStr, $cacheKey) {
            try {
                $tracked = Cache::get("emp_shift_keys:{$employee->id}", []);
                if (! in_array($cacheKey, $tracked, true)) {
                    $tracked[] = $cacheKey;
                    Cache::put("emp_shift_keys:{$employee->id}", $tracked, 86400);
                }
            } catch (\Throwable $e) {
                // Ignore cache tracking errors
            }

            $dateObj = Carbon::parse($dateStr);
            $dayName = strtolower($dateObj->format('l'));
            $dayShort = strtolower($dateObj->format('D'));
            $dayIso = $dateObj->dayOfWeekIso;
            $dayNum = $dateObj->dayOfWeek;

            $dateUpper = $this->dateUpperBound($dateStr);
            $assignments = EmployeeShiftAssignment::where('employee_id', $employee->id)
                ->where('effective_from', '<=', $dateUpper)
                ->where(function ($q) use ($dateStr) {
                    $q->whereNull('effective_to')
                        ->orWhere('effective_to', '>=', $dateStr);
                })
                ->orderBy('effective_from', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            foreach ($assignments as $assignment) {
                if (! $assignment->shift_id) {
                    continue;
                }
                if (empty($assignment->assigned_days)) {
                    return $assignment->shift_id;
                }
                $days = array_map(fn ($d) => is_string($d) ? strtolower(trim($d)) : $d, $assignment->assigned_days);
                if (in_array($dayName, $days, true) || in_array($dayShort, $days, true) || in_array($dayIso, $days, true) || in_array($dayNum, $days, true)) {
                    return $assignment->shift_id;
                }
            }

            if ($employee->shift_id) {
                return $employee->shift_id;
            }

            return Shift::where('is_active', true)
                ->where(function ($q) use ($employee) {
                    if ($employee->organization_id) {
                        $q->where('organization_id', $employee->organization_id)
                            ->orWhereNull('organization_id');
                    } else {
                        $q->whereNull('organization_id');
                    }
                })
                ->orderByRaw('CASE WHEN organization_id IS NOT NULL THEN 0 ELSE 1 END')
                ->first()?->id;
        });

        if (is_object($shiftId) && $shiftId instanceof Shift) {
            return $shiftId;
        }

        if (! $shiftId) {
            return null;
        }

        $shiftsMap = $this->getCachedShiftsMap();
        $shift = $shiftsMap->get((int) $shiftId);

        if (! $shift) {
            // Refresh map once in case Shift was created directly via Eloquent without controller invalidation
            Cache::forget(self::ALL_SHIFTS_CACHE_KEY);
            $shift = $this->getCachedShiftsMap()->get((int) $shiftId);
        }

        return $shift;
    }

    public function getCachedShiftsMap(): Collection
    {
        return Cache::rememberForever(self::ALL_SHIFTS_CACHE_KEY, function () {
            return Shift::all()->keyBy('id');
        });
    }

    public static function invalidateAllShiftsCache(): void
    {
        try {
            Cache::forget(self::ALL_SHIFTS_CACHE_KEY);
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }

    /**
     * Invalidate shift cache for a single employee in O(1) without blocking Redis KEYS.
     */
    public static function invalidateEmployeeShiftCache(int $employeeId): void
    {
        try {
            Cache::increment("emp_shift_v:{$employeeId}");
            $trackedKeys = Cache::get("emp_shift_keys:{$employeeId}", []);
            if (! empty($trackedKeys)) {
                foreach ($trackedKeys as $k) {
                    Cache::forget($k);
                }
                Cache::forget("emp_shift_keys:{$employeeId}");
            }
        } catch (\Throwable $e) {
            // Graceful fallback
        }
    }

    /**
     * Invalidate shift cache for multiple employees in bulk without blocking Redis KEYS.
     *
     * @param  array<int>  $employeeIds
     */
    public static function invalidateShiftCacheForEmployees(array $employeeIds): void
    {
        foreach ($employeeIds as $id) {
            self::invalidateEmployeeShiftCache((int) $id);
        }
    }

    /**
     * Check if a given date is a holiday (cached per year).
     */
    public function isHoliday(Carbon $date, ?Employee $employee = null): bool
    {
        return $this->findHoliday($date, $employee) !== null;
    }

    /**
     * Find the matching holiday metadata array for a given date and optional employee.
     *
     * @return array<string, mixed>|null
     */
    public function findHoliday(Carbon $date, ?Employee $employee = null): ?array
    {
        $year = $date->year;

        $holidays = Cache::remember("holidays_{$year}", 3600, function () use ($year) {
            $yearEnd = $this->dateUpperBound("{$year}-12-31");
            $records = Holiday::whereBetween('date', ["{$year}-01-01", $yearEnd])
                ->orWhere('is_recurring', true)
                ->get();

            try {
                Cache::put("holiday_ids_{$year}", $records->pluck('id')->toArray(), 3600);
            } catch (\Throwable $e) {
                // Ignore cache put issues
            }

            return $records->map(function ($h) {
                return [
                    'id' => $h->id,
                    'organization_id' => $h->organization_id,
                    'name' => $h->name,
                    'date' => $h->date instanceof Carbon ? $h->date->format('Y-m-d') : (string) $h->date,
                    'type' => $h->type,
                    'payroll_type' => $h->payroll_type ?? null,
                    'is_paid_if_unworked' => $h->is_paid_if_unworked ?? true,
                    'is_recurring' => (bool) $h->is_recurring,
                    'applies_to' => $h->applies_to,
                ];
            })->all();
        });

        if (! Cache::has("holiday_ids_{$year}")) {
            try {
                $ids = is_array($holidays)
                    ? array_filter(array_map(fn ($item) => is_array($item) ? ($item['id'] ?? null) : (is_object($item) ? ($item->id ?? null) : $item), $holidays))
                    : [];
                Cache::put("holiday_ids_{$year}", array_values($ids), 3600);
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        if (! is_array($holidays) && ! ($holidays instanceof Collection)) {
            $holidays = [];
        }

        $dateStr = $date->format('Y-m-d');
        foreach ($holidays as $h) {
            if (! is_object($h) && ! is_array($h)) {
                continue;
            }

            if (is_array($h)) {
                $orgId = $h['organization_id'] ?? null;
                if ($employee && $orgId && $employee->organization_id && (int) $orgId !== (int) $employee->organization_id) {
                    continue;
                }

                $applies = $h['applies_to'] ?? null;
                if ($employee && ! empty($applies)) {
                    if (isset($applies['departments']) && is_array($applies['departments']) && ! in_array($employee->department_id, $applies['departments'])) {
                        continue;
                    }
                    if (isset($applies['locations']) && is_array($applies['locations']) && ! in_array($employee->location_id, $applies['locations'])) {
                        continue;
                    }
                    if (array_is_list($applies) && ! empty($applies) && ! in_array($employee->department_id, $applies)) {
                        continue;
                    }
                }

                $hDateRaw = $h['date'] ?? null;
                if (! $hDateRaw) {
                    continue;
                }
                $hDate = $hDateRaw instanceof Carbon ? $hDateRaw : Carbon::parse($hDateRaw);
                if ($hDate->format('Y-m-d') === $dateStr) {
                    return $h;
                }
                if (! empty($h['is_recurring']) && (int) $hDate->month === (int) $date->month && (int) $hDate->day === (int) $date->day) {
                    return $h;
                }

                continue;
            }

            if ($h instanceof Holiday) {
                if ($employee && $h->organization_id && $employee->organization_id && (int) $h->organization_id !== (int) $employee->organization_id) {
                    continue;
                }
                if ($employee && ! $h->appliesToEmployee($employee)) {
                    continue;
                }
                if ($h->isHolidayOn($date)) {
                    return [
                        'id' => $h->id,
                        'organization_id' => $h->organization_id,
                        'name' => $h->name,
                        'date' => $h->date instanceof Carbon ? $h->date->format('Y-m-d') : (string) $h->date,
                        'type' => $h->type,
                        'payroll_type' => $h->payroll_type ?? null,
                        'is_paid_if_unworked' => $h->is_paid_if_unworked ?? true,
                        'is_recurring' => (bool) $h->is_recurring,
                        'applies_to' => $h->applies_to,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Process/recalculate daily attendance for a specific employee and date.
     */
    public function processDay(Employee $employee, Carbon|string $date): AttendanceRecord
    {
        return $this->recalculateDailyAttendance($employee, $date);
    }

    /**
     * Recalculate and upsert daily attendance record.
     */
    public function recalculateDailyAttendance(Employee $employee, string|Carbon $date): AttendanceRecord
    {
        $appTz = config('app.timezone', 'Asia/Manila');
        $tz = $this->resolveEmployeeTimezone($employee);
        $dateObj = is_string($date) ? Carbon::parse($date, $tz)->startOfDay() : $date->copy()->setTimezone($tz)->startOfDay();
        $dateStr = $dateObj->format('Y-m-d');
        $shift = $this->resolveEffectiveShift($employee, $dateObj);

        $existing = AttendanceRecord::where('employee_id', $employee->id)
            ->where('date', $dateStr)
            ->first();

        $lockedRun = $this->isDateLockedForEmployee($employee, $dateStr);
        if ($lockedRun) {
            throw new PeriodLockedException($dateStr, $lockedRun->run_code);
        }

        if ($existing && ! empty($existing->locked_by_payroll_run_id)) {
            return $existing;
        }

        // Pre-hire / Post-separation Guard
        $beforeJoining = $employee->date_of_joining && $dateStr < $employee->date_of_joining->toDateString();
        $afterLeaving = $employee->date_of_leaving && $dateStr > $employee->date_of_leaving->toDateString();

        if ($beforeJoining || $afterLeaving) {
            return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
                'shift_id' => $shift?->id,
                'first_clock_in' => null,
                'last_clock_out' => null,
                'total_work_hours' => 0.0,
                'overtime_hours' => 0.0,
                'status' => 'not_employed',
                'is_late' => false,
                'late_minutes' => 0,
                'is_early_out' => false,
                'early_out_minutes' => 0,
                'source' => 'auto',
                'work_day_type' => 'regular',
                'worked_minutes' => 0,
                'undertime_minutes' => 0,
                'overtime_minutes' => 0,
                'approved_overtime_minutes' => 0,
                'night_diff_minutes' => 0,
                'is_anomaly' => false,
                'anomaly_type' => null,
            ]);
        }

        // Single-Attribution Shift Window Query
        [$winStart, $winEnd] = $this->getShiftWindowBounds($dateObj, $shift, $tz);
        $candidatePunches = AttendancePunch::where('employee_id', $employee->id)
            ->whereBetween('punch_time', [
                $winStart->copy()->setTimezone($appTz),
                $winEnd->copy()->setTimezone($appTz),
            ])
            ->orderBy('punch_time', 'asc')
            ->get();

        $punches = $candidatePunches->filter(function ($p) use ($employee, $tz, $appTz, $dateStr) {
            $pTime = $this->parseDbTime($p->punch_time, $tz, $appTz);

            return $this->resolveWorkDate($employee, $pTime)->toDateString() === $dateStr;
        })->values();

        // Day Classification (computed independently of punches)
        $isRestDay = $employee->isRestDay($dateObj);
        $holiday = $this->findHoliday($dateObj, $employee);
        $isHoliday = $holiday !== null;
        $workDayType = $this->classifyWorkDayType($isRestDay, $holiday);
        $isNonRegularDay = in_array($workDayType, [
            'rest_day',
            'regular_holiday',
            'special_non_working',
            'rest_day_regular_holiday',
            'rest_day_special_non_working',
        ], true);

        // Approved Leave lookup covering $dateStr
        $dateUpper = $this->dateUpperBound($dateStr);
        $approvedLeave = LeaveRequest::with('leaveType')
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->where('start_date', '<=', $dateUpper)
            ->where('end_date', '>=', $dateStr)
            ->first();
        $dayPortion = $approvedLeave?->day_portion ?? 'full_day';

        // No-Punch Precedence
        if ($punches->isEmpty()) {
            $isPaidHoliday = $isHoliday && (bool) ($holiday['is_paid_if_unworked'] ?? true);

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

            return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
                'shift_id' => $shift?->id,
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
            ]);
        }

        // Pairing Modes & Incomplete Punch Anomaly Detection
        $pairingMode = $shift?->pairing_mode ?? 'first_in_last_out';
        $breakMinutes = $shift ? (int) $shift->break_duration_minutes : 0;
        $paidBreak = (bool) ($shift?->paid_break ?? false);
        $breakAfterMinutes = (int) round((float) ($shift?->break_deduction_after_hours ?? 5.0) * 60);

        $firstIn = null;
        $lastOut = null;
        $grossMinutes = 0;
        $breakDeducted = 0;
        $netMinutes = 0;
        $isAnomaly = false;
        $anomalyType = null;
        $nightDiffMinutes = 0;

        $orgId = $employee->organization_id;
        [$ndStartStr, $ndEndStr] = $this->resolveNightDiffWindow($orgId);
        $ndEligible = (bool) ($shift?->night_diff_eligible ?? true);

        if ($punches->count() === 1) {
            $onlyPunch = $punches->first();
            $onlyTime = $this->parseDbTime($onlyPunch->punch_time, $tz, $appTz);
            if ($onlyPunch->direction === 'out') {
                $lastOut = $onlyTime;
                $anomalyType = 'MISSING_IN';
            } else {
                $firstIn = $onlyTime;
                $anomalyType = 'MISSING_OUT';
            }
            $isAnomaly = true;
            $this->notifyIncompletePunch($employee, $dateStr, $anomalyType);

            return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
                'shift_id' => $shift?->id,
                'first_clock_in' => $firstIn,
                'last_clock_out' => $lastOut,
                'total_work_hours' => 0.0,
                'overtime_hours' => 0.0,
                'status' => 'incomplete',
                'is_late' => false,
                'late_minutes' => 0,
                'is_early_out' => false,
                'early_out_minutes' => 0,
                'source' => 'auto',
                'remarks' => "[ANOMALY: {$anomalyType}] Single punch detected; submit regularization.",
                'work_day_type' => $workDayType,
                'worked_minutes' => 0,
                'undertime_minutes' => 0,
                'overtime_minutes' => 0,
                'approved_overtime_minutes' => 0,
                'night_diff_minutes' => 0,
                'is_anomaly' => true,
                'anomaly_type' => $anomalyType,
            ]);
        }

        if ($pairingMode === 'multi_segment_pairs') {
            $segments = [];
            $openIn = null;
            foreach ($punches as $p) {
                $pTime = $this->parseDbTime($p->punch_time, $tz, $appTz);
                if ($p->direction === 'in') {
                    if ($openIn === null) {
                        $openIn = $pTime;
                    }
                } elseif ($p->direction === 'out') {
                    if ($openIn !== null && $pTime->gt($openIn)) {
                        $segments[] = [$openIn, $pTime];
                        $openIn = null;
                    }
                } else {
                    if ($openIn === null) {
                        $openIn = $pTime;
                    } elseif ($pTime->gt($openIn)) {
                        $segments[] = [$openIn, $pTime];
                        $openIn = null;
                    }
                }
            }

            if ($openIn !== null) {
                $isAnomaly = true;
                $anomalyType = 'ODD_PUNCH_COUNT';
            }

            if (empty($segments)) {
                $firstIn = $this->parseDbTime($punches->first()->punch_time, $tz, $appTz);
                $anomalyType = $anomalyType ?? 'MISSING_OUT';
                $isAnomaly = true;
                $this->notifyIncompletePunch($employee, $dateStr, $anomalyType);

                return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
                    'shift_id' => $shift?->id,
                    'first_clock_in' => $firstIn,
                    'last_clock_out' => null,
                    'total_work_hours' => 0.0,
                    'overtime_hours' => 0.0,
                    'status' => 'incomplete',
                    'is_late' => false,
                    'late_minutes' => 0,
                    'is_early_out' => false,
                    'early_out_minutes' => 0,
                    'source' => 'auto',
                    'remarks' => "[ANOMALY: {$anomalyType}] Unpaired punches detected; submit regularization.",
                    'work_day_type' => $workDayType,
                    'worked_minutes' => 0,
                    'undertime_minutes' => 0,
                    'overtime_minutes' => 0,
                    'approved_overtime_minutes' => 0,
                    'night_diff_minutes' => 0,
                    'is_anomaly' => true,
                    'anomaly_type' => $anomalyType,
                ]);
            }

            $firstIn = $segments[0][0];
            $lastOut = $segments[count($segments) - 1][1];
            $actualBreakMinutes = 0;
            $rawNdOverlap = 0;

            foreach ($segments as $idx => [$segIn, $segOut]) {
                $segMin = (int) floor(($segOut->getTimestamp() - $segIn->getTimestamp()) / 60);
                $grossMinutes += max(0, $segMin);
                if ($ndEligible) {
                    $rawNdOverlap += $this->calculateNightDiffOverlapMinutes($segIn, $segOut, $dateObj, $ndStartStr, $ndEndStr, $tz);
                }
                if ($idx > 0) {
                    $prevOut = $segments[$idx - 1][1];
                    $actualBreakMinutes += max(0, (int) floor(($segIn->getTimestamp() - $prevOut->getTimestamp()) / 60));
                }
            }

            if (! $paidBreak && $grossMinutes >= $breakAfterMinutes) {
                $breakDeducted = max(0, $breakMinutes - $actualBreakMinutes);
            }
            $netMinutes = max(0, $grossMinutes - $breakDeducted);
            $nonNdGross = max(0, $grossMinutes - $rawNdOverlap);
            $nightDiffMinutes = $ndEligible
                ? max(0, $rawNdOverlap - max(0, $breakDeducted - $nonNdGross))
                : 0;
        } else {
            // Mode A: first_in_last_out
            $firstInPunch = $punches->firstWhere('direction', 'in') ?? $punches->first();
            $firstIn = $firstInPunch ? $this->parseDbTime($firstInPunch->punch_time, $tz, $appTz) : null;

            $lastOutPunch = $punches->where('direction', 'out')->last() ?? ($punches->count() > 1 ? $punches->last() : null);
            $lastOut = $lastOutPunch ? $this->parseDbTime($lastOutPunch->punch_time, $tz, $appTz) : null;

            if (! $firstIn || ! $lastOut || $lastOut->getTimestamp() <= $firstIn->getTimestamp()) {
                $anomalyType = ! $firstIn ? 'MISSING_IN' : 'MISSING_OUT';
                $this->notifyIncompletePunch($employee, $dateStr, $anomalyType);

                return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
                    'shift_id' => $shift?->id,
                    'first_clock_in' => $firstIn,
                    'last_clock_out' => $lastOut,
                    'total_work_hours' => 0.0,
                    'overtime_hours' => 0.0,
                    'status' => 'incomplete',
                    'is_late' => false,
                    'late_minutes' => 0,
                    'is_early_out' => false,
                    'early_out_minutes' => 0,
                    'source' => 'auto',
                    'remarks' => "[ANOMALY: {$anomalyType}] Missing paired punch; submit regularization.",
                    'work_day_type' => $workDayType,
                    'worked_minutes' => 0,
                    'undertime_minutes' => 0,
                    'overtime_minutes' => 0,
                    'approved_overtime_minutes' => 0,
                    'night_diff_minutes' => 0,
                    'is_anomaly' => true,
                    'anomaly_type' => $anomalyType,
                ]);
            }

            $grossMinutes = (int) floor(($lastOut->getTimestamp() - $firstIn->getTimestamp()) / 60);
            if (! $paidBreak && $grossMinutes >= $breakAfterMinutes) {
                $breakDeducted = $breakMinutes;
            }
            $netMinutes = max(0, $grossMinutes - $breakDeducted);

            if ($ndEligible) {
                $rawNdOverlap = $this->calculateNightDiffOverlapMinutes($firstIn, $lastOut, $dateObj, $ndStartStr, $ndEndStr, $tz);
                $nonNdGross = max(0, $grossMinutes - $rawNdOverlap);
                $nightDiffMinutes = max(0, $rawNdOverlap - max(0, $breakDeducted - $nonNdGross));
            }
        }

        $totalHours = round($netMinutes / 60.0, 2, PHP_ROUND_HALF_UP);

        // Scheduled start/end anchored strictly to $workDate ($dateStr)
        $scheduledStart = ($shift && $shift->shift_start && ! $shift->is_flexible)
            ? Carbon::parse($dateStr.' '.$shift->shift_start, $tz)
            : null;
        $scheduledEnd = ($shift && $scheduledStart)
            ? $scheduledStart->copy()->addMinutes($shift->durationMinutes(false))
            : null;

        // Late Calculation
        $isLate = false;
        $lateMinutes = 0;
        if ($scheduledStart && $firstIn && ! $isNonRegularDay && $dayPortion !== 'first_half') {
            $grace = (int) ($shift->grace_period_minutes ?? 0);
            $lateMode = (string) ($shift->late_calculation_mode ?? 'from_shift_start');
            $lateMinutes = $this->calculateLateMinutes($firstIn, $scheduledStart, $grace, $lateMode);
            $isLate = $lateMinutes > 0;
        }

        // Early-Out & Undertime Calculation
        $isEarlyOut = false;
        $earlyOutMinutes = 0;
        $undertimeMinutes = 0;
        if ($shift && ! $isNonRegularDay && $dayPortion !== 'second_half') {
            if ($shift->is_flexible) {
                $minFullDayMin = (int) round((float) ($shift->min_hours_full_day ?? 8.0) * 60);
                $undertimeMinutes = max(0, $minFullDayMin - $netMinutes);
            } elseif ($scheduledEnd && $lastOut) {
                $earlyThreshold = (int) ($shift->early_out_threshold_minutes ?? 0);
                $earlyOutMinutes = $this->calculateEarlyOutMinutes($lastOut, $scheduledEnd, $earlyThreshold, $shift->isOvernight());
                $isEarlyOut = $earlyOutMinutes > 0;
                $undertimeMinutes = $lastOut->lt($scheduledEnd)
                    ? (int) ceil(($scheduledEnd->getTimestamp() - $lastOut->getTimestamp()) / 60)
                    : 0;
            }
        }

        // Overtime Calculation (non-double-counted on holidays/rest days)
        $minFullDay = $shift ? (float) ($shift->min_hours_full_day ?? 8.0) : 8.0;
        $minFullDayMinutes = (int) round($minFullDay * 60);
        $otEligible = (bool) ($shift?->overtime_eligible ?? true);
        $otThreshold = (int) ($shift?->overtime_threshold_minutes ?? SettingService::get('attendance.overtime_threshold_minutes', 30, $orgId) ?? 30);

        $overtimeMinutes = 0;
        if ($otEligible && $netMinutes > $minFullDayMinutes) {
            $rawOt = $netMinutes - $minFullDayMinutes;
            if ($rawOt >= $otThreshold) {
                $overtimeMinutes = $rawOt;
            }
        }
        $overtimeHours = round($overtimeMinutes / 60.0, 2, PHP_ROUND_HALF_UP);
        $approvedOvertimeMinutes = $this->resolveApprovedOvertimeMinutes($employee, $dateStr, $overtimeMinutes);

        // Status Classification
        $halfDayThreshold = $shift ? (float) ($shift->half_day_threshold_hours ?? 4.0) : 4.0;
        if ($approvedLeave && in_array($dayPortion, ['first_half', 'second_half'], true)) {
            $status = 'half_day';
        } elseif ($totalHours > 0 && $totalHours < $halfDayThreshold) {
            $status = 'half_day';
        } elseif ($isLate && $isEarlyOut) {
            $status = 'late_and_early_out';
        } elseif ($isLate) {
            $status = 'late';
        } elseif ($isEarlyOut) {
            $status = 'early_out';
        } else {
            $status = 'present';
        }

        $remarks = $isAnomaly ? "[ANOMALY: {$anomalyType}] Odd punch count detected." : ($existing?->remarks);

        return $this->saveAttendanceRecord($employee, $dateStr, $existing, [
            'shift_id' => $shift?->id,
            'first_clock_in' => $firstIn,
            'last_clock_out' => $lastOut,
            'total_work_hours' => $totalHours,
            'overtime_hours' => $overtimeHours,
            'status' => $status,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'is_early_out' => $isEarlyOut,
            'early_out_minutes' => $earlyOutMinutes,
            'source' => 'auto',
            'remarks' => $remarks,
            'work_day_type' => $workDayType,
            'worked_minutes' => $netMinutes,
            'undertime_minutes' => $undertimeMinutes,
            'overtime_minutes' => $overtimeMinutes,
            'approved_overtime_minutes' => $approvedOvertimeMinutes,
            'night_diff_minutes' => $nightDiffMinutes,
            'is_anomaly' => $isAnomaly,
            'anomaly_type' => $anomalyType,
        ]);
    }

    /**
     * Calculate late minutes from scheduled start.
     */
    public function calculateLateMinutes(
        Carbon|string $clockIn,
        Carbon|string $shiftStart,
        int $graceMinutes = 0,
        string $mode = 'from_shift_start'
    ): int {
        $in = is_string($clockIn) ? Carbon::parse($clockIn) : $clockIn->copy();

        if (is_string($shiftStart) && strlen(trim($shiftStart)) <= 8) {
            $start = Carbon::parse($in->format('Y-m-d').' '.trim($shiftStart), $in->timezone);
        } else {
            $start = is_string($shiftStart) ? Carbon::parse($shiftStart, $in->timezone) : $shiftStart->copy();
        }

        $graceCutoff = $start->copy()->addMinutes($graceMinutes);

        if ($in->getTimestamp() <= $graceCutoff->getTimestamp()) {
            return 0;
        }

        $anchor = $mode === 'after_grace' ? $graceCutoff : $start;

        return max(0, (int) ceil(($in->getTimestamp() - $anchor->getTimestamp()) / 60));
    }

    /**
     * Calculate early out minutes before scheduled end.
     */
    public function calculateEarlyOutMinutes(
        Carbon|string $clockOut,
        Carbon|string $shiftEnd,
        int $earlyOutThreshold = 0,
        bool $isOvernight = false
    ): int {
        $out = is_string($clockOut) ? Carbon::parse($clockOut) : $clockOut->copy();

        if (is_string($shiftEnd) && strlen(trim($shiftEnd)) <= 8) {
            $end = Carbon::parse($out->format('Y-m-d').' '.trim($shiftEnd), $out->timezone);
            if ($isOvernight && $end->lt($out) && $out->hour >= 12) {
                $end->addDay();
            }
        } else {
            $end = is_string($shiftEnd) ? Carbon::parse($shiftEnd, $out->timezone) : $shiftEnd->copy();
        }

        $thresholdCutoff = $end->copy()->subMinutes($earlyOutThreshold);

        if ($out->getTimestamp() >= $thresholdCutoff->getTimestamp()) {
            return 0;
        }

        return max(0, (int) ceil(($end->getTimestamp() - $out->getTimestamp()) / 60));
    }

    /**
     * Calculate net work hours minus unpaid break.
     */
    public function calculateNetWorkHours(Carbon|string $clockIn, Carbon|string $clockOut, int $breakMinutes = 0): float
    {
        $in = is_string($clockIn) ? Carbon::parse($clockIn) : $clockIn->copy();
        $out = is_string($clockOut) ? Carbon::parse($clockOut) : $clockOut->copy();

        $diffSeconds = $out->getTimestamp() - $in->getTimestamp();
        if ($diffSeconds <= 0) {
            return 0.0;
        }

        $totalMinutes = (int) floor($diffSeconds / 60);
        $netMinutes = max(0, $totalMinutes - $breakMinutes);

        return round($netMinutes / 60.0, 2, PHP_ROUND_HALF_UP);
    }

    /**
     * Calculate overtime hours beyond minimum full day requirement.
     */
    public function calculateOvertimeHours(float $netWorkHours, float $minFullDayHours = 8.0): float
    {
        if ($netWorkHours <= $minFullDayHours) {
            return 0.0;
        }

        return round($netWorkHours - $minFullDayHours, 2, PHP_ROUND_HALF_UP);
    }

    public function resolveEmployeeTimezone(Employee $employee): string
    {
        if ($employee->relationLoaded('organization') && $employee->organization?->timezone) {
            return $employee->organization->timezone;
        }

        if ($employee->organization_id && $employee->organization?->timezone) {
            return $employee->organization->timezone;
        }

        return (string) SettingService::get(
            'system.timezone',
            config('app.timezone', 'Asia/Manila'),
            $employee->organization_id
        );
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function getShiftWindowBounds(Carbon $workDate, ?Shift $shift, string $tz): array
    {
        $dateStr = $workDate->toDateString();
        $preWin = (int) ($shift?->pre_shift_window_minutes ?? 240);
        $postWin = (int) ($shift?->post_shift_cutoff_minutes ?? 360);

        if ($shift && $shift->isOvernight() && $shift->shift_start && $shift->shift_end) {
            $start = Carbon::parse($dateStr.' '.$shift->shift_start, $tz)->subMinutes($preWin);
            $end = Carbon::parse($dateStr.' '.$shift->shift_end, $tz)->addDay()->addMinutes($postWin);

            return [$start, $end];
        }

        return [
            $workDate->copy()->startOfDay(),
            $workDate->copy()->addDay()->startOfDay()->addMinutes($postWin),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $holiday
     */
    private function classifyWorkDayType(bool $isRestDay, ?array $holiday): string
    {
        if ($holiday) {
            $payrollType = $holiday['payroll_type'] ?? null;
            if (! $payrollType) {
                $payrollType = match ($holiday['type'] ?? 'public') {
                    'company' => 'company_holiday',
                    'optional', 'special', 'special_non_working' => 'special_non_working',
                    default => 'regular_holiday',
                };
            }

            if ($isRestDay) {
                if ($payrollType === 'regular_holiday') {
                    return 'rest_day_regular_holiday';
                }
                if ($payrollType === 'special_non_working') {
                    return 'rest_day_special_non_working';
                }
            }

            return $payrollType;
        }

        return $isRestDay ? 'rest_day' : 'regular';
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveNightDiffWindow(?int $orgId): array
    {
        if ($orgId) {
            $this->registerPolicyCacheListeners();
            $orgVersion = (int) Cache::get("payroll_policy_v:org:{$orgId}", 0);
            $cacheKey = "org_default_policy:{$orgId}:v{$orgVersion}";

            $cached = Cache::remember($cacheKey, 300, function () use ($orgId) {
                return PayrollPolicy::where('organization_id', $orgId)
                    ->where('is_default', true)
                    ->first() ?? false;
            });

            if ($cached instanceof PayrollPolicy && $cached->night_diff_start && $cached->night_diff_end) {
                return [$cached->night_diff_start, $cached->night_diff_end];
            }
        }

        return ['22:00:00', '06:00:00'];
    }

    private function calculateNightDiffOverlapMinutes(
        Carbon $segIn,
        Carbon $segOut,
        Carbon $workDate,
        string $ndStartStr,
        string $ndEndStr,
        string $tz
    ): int {
        $dateStr = $workDate->toDateString();
        $ndStart1 = Carbon::parse($dateStr.' '.$ndStartStr, $tz);
        $ndEnd1 = Carbon::parse($dateStr.' '.$ndEndStr, $tz);

        $windows = [];
        if ($ndEnd1->lte($ndStart1)) {
            // Early morning tail on workDate (00:00 .. nd_end) + primary night window (workDate nd_start .. workDate+1 nd_end)
            $windows[] = [$workDate->copy()->startOfDay(), $ndEnd1->copy()];
            $windows[] = [$ndStart1->copy(), $ndEnd1->copy()->addDay()];
        } else {
            $windows[] = [$ndStart1, $ndEnd1];
        }

        $totalOverlap = 0;
        foreach ($windows as [$wStart, $wEnd]) {
            $overlapStart = max($segIn->getTimestamp(), $wStart->getTimestamp());
            $overlapEnd = min($segOut->getTimestamp(), $wEnd->getTimestamp());
            if ($overlapEnd > $overlapStart) {
                $totalOverlap += (int) floor(($overlapEnd - $overlapStart) / 60);
            }
        }

        return $totalOverlap;
    }

    private function notifyIncompletePunch(Employee $employee, string $dateStr, string $anomalyType): void
    {
        $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
        if ($employee->user_id) {
            NotificationService::notifyUser(
                $employee->user_id,
                'Incomplete Attendance Punch',
                "Your attendance on {$dateStr} is incomplete ({$anomalyType}). Please submit a regularization request.",
                'warning',
                'regularization',
                '#selfservice',
                ['employee_id' => $employee->id, 'date' => $dateStr, 'anomaly_type' => $anomalyType]
            );
        }

        NotificationService::notifyRolesThrottled(
            "incomplete_punch:{$employee->id}:{$dateStr}",
            300,
            ['super-admin', 'admin', 'hr-manager'],
            'Incomplete Attendance Detected',
            "{$empName} has an incomplete punch ({$anomalyType}) on {$dateStr}.",
            'warning',
            'attendance',
            '#attendance',
            ['employee_id' => $employee->id, 'date' => $dateStr, 'anomaly_type' => $anomalyType]
        );
    }

    /**
     * Persist attendance record changes.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveAttendanceRecord(
        Employee $employee,
        string $dateStr,
        ?AttendanceRecord $existing,
        array $data
    ): AttendanceRecord {
        $appTz = config('app.timezone', 'Asia/Manila');
        foreach (['first_clock_in', 'last_clock_out'] as $dtField) {
            if (isset($data[$dtField]) && $data[$dtField] instanceof \DateTimeInterface) {
                $data[$dtField] = Carbon::instance($data[$dtField])->copy()->setTimezone($appTz);
            }
        }

        if ($existing) {
            $existing->update($data);

            return $existing->fresh();
        }

        return AttendanceRecord::create(array_merge(
            ['employee_id' => $employee->id, 'date' => $dateStr],
            $data
        ));
    }

    private function parseDbTime(mixed $value, string $tz, string $appTz): Carbon
    {
        $carbon = $value instanceof \DateTimeInterface
            ? Carbon::instance($value)
            : Carbon::parse((string) $value, $appTz);

        return $carbon->copy()->setTimezone($tz);
    }

    /**
     * Return a driver-safe upper bound for DATE columns (handles SQLite 'Y-m-d 00:00:00' string casts).
     */
    private function dateUpperBound(string $dateStr): string
    {
        return DB::getDriverName() === 'sqlite' ? "{$dateStr} 23:59:59" : $dateStr;
    }

    /**
     * Preload FINALIZED/PAID payroll runs overlapping $dateStr and active compensation group mappings once
     * so bulk jobs (DailyAttendanceFinalizerJob) evaluate date locks in O(1) memory with 0 per-employee SQL queries.
     *
     * @return array{
     *     date: string,
     *     org_wide_runs: array<int, PayrollRun>,
     *     group_runs: array<string, PayrollRun>,
     *     emp_group_map: array<int, int|null>
     * }
     */
    public function preloadDateLockContext(string $dateStr): array
    {
        $dateUpper = $this->dateUpperBound($dateStr);

        $lockedRuns = PayrollRun::query()
            ->select(['id', 'organization_id', 'payroll_group_id', 'run_code', 'status'])
            ->whereIn('status', [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID])
            ->where('period_start', '<=', $dateUpper)
            ->where('period_end', '>=', $dateStr)
            ->get();

        $orgWideRuns = [];
        $groupRuns = [];

        foreach ($lockedRuns as $run) {
            $orgId = (int) $run->organization_id;
            if ($run->payroll_group_id === null) {
                $orgWideRuns[$orgId] ??= $run;
            } else {
                $key = "{$orgId}:".(int) $run->payroll_group_id;
                $groupRuns[$key] ??= $run;
            }
        }

        $empGroupMap = [];
        if (! empty($groupRuns)) {
            $profiles = EmployeeCompensationProfile::query()
                ->select(['id', 'employee_id', 'payroll_group_id', 'effective_from'])
                ->where('is_active', true)
                ->where('effective_from', '<=', $dateUpper)
                ->where(function ($q) use ($dateStr) {
                    $q->whereNull('effective_to')
                        ->orWhere('effective_to', '>=', $dateStr);
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->get();

            foreach ($profiles as $profile) {
                $empId = (int) $profile->employee_id;
                if (! array_key_exists($empId, $empGroupMap)) {
                    $empGroupMap[$empId] = $profile->payroll_group_id !== null
                        ? (int) $profile->payroll_group_id
                        : null;
                }
            }
        }

        return [
            'date' => $dateStr,
            'org_wide_runs' => $orgWideRuns,
            'group_runs' => $groupRuns,
            'emp_group_map' => $empGroupMap,
        ];
    }

    /**
     * Check whether a work date is locked by a finalized/paid payroll run for the given employee.
     * When $preloadedLockContext is supplied (from preloadDateLockContext), evaluates purely in memory.
     *
     * @param  array{date: string, org_wide_runs: array<int, PayrollRun>, group_runs: array<string, PayrollRun>, emp_group_map: array<int, int|null>}|null  $preloadedLockContext
     */
    public function isDateLockedForEmployee(Employee $employee, string $dateStr, ?array $preloadedLockContext = null): ?PayrollRun
    {
        if ($preloadedLockContext !== null) {
            if (! $employee->organization_id) {
                return null;
            }

            $orgId = (int) $employee->organization_id;
            if (isset($preloadedLockContext['org_wide_runs'][$orgId])) {
                return $preloadedLockContext['org_wide_runs'][$orgId];
            }

            if (! empty($preloadedLockContext['group_runs'])) {
                $groupId = $preloadedLockContext['emp_group_map'][$employee->id] ?? null;
                if ($groupId !== null) {
                    $key = "{$orgId}:{$groupId}";
                    if (isset($preloadedLockContext['group_runs'][$key])) {
                        return $preloadedLockContext['group_runs'][$key];
                    }
                }
            }

            return null;
        }

        $dateUpper = $this->dateUpperBound($dateStr);

        $lockedRunId = AttendanceRecord::where('employee_id', $employee->id)
            ->where('date', $dateStr)
            ->value('locked_by_payroll_run_id');

        if ($lockedRunId) {
            $run = PayrollRun::find($lockedRunId);
            if ($run && in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID], true)) {
                return $run;
            }
        }

        if (! $employee->organization_id) {
            return null;
        }

        $overlappingRuns = PayrollRun::where('organization_id', $employee->organization_id)
            ->whereIn('status', [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID])
            ->where('period_start', '<=', $dateUpper)
            ->where('period_end', '>=', $dateStr)
            ->get();

        if ($overlappingRuns->isEmpty()) {
            return null;
        }

        $orgWideRun = $overlappingRuns->first(fn (PayrollRun $r) => $r->payroll_group_id === null);
        if ($orgWideRun) {
            return $orgWideRun;
        }

        $groupId = EmployeeCompensationProfile::where('employee_id', $employee->id)
            ->where('is_active', true)
            ->where('effective_from', '<=', $dateUpper)
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $dateStr);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->value('payroll_group_id');

        if (! $groupId) {
            return null;
        }

        return $overlappingRuns->first(fn (PayrollRun $r) => (int) $r->payroll_group_id === (int) $groupId);
    }

    /**
     * Assert a work date is not locked by a finalized/paid payroll run, or throw PeriodLockedException (HTTP 422).
     */
    public function assertDateNotLockedForEmployee(Employee $employee, string $dateStr): void
    {
        $lockedRun = $this->isDateLockedForEmployee($employee, $dateStr);
        if ($lockedRun) {
            throw new PeriodLockedException($dateStr, $lockedRun->run_code);
        }
    }

    /**
     * Invalidate cached employee policy resolution in O(1) via version counter.
     */
    public static function invalidateEmployeePolicyCache(int $employeeId): void
    {
        try {
            Cache::increment("payroll_policy_v:emp:{$employeeId}");
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }

    /**
     * Invalidate cached organization payroll policies in O(1) via version counter.
     */
    public static function invalidateOrgPolicyCache(int $organizationId): void
    {
        try {
            Cache::increment("payroll_policy_v:org:{$organizationId}");
        } catch (\Throwable) {
            // Ignore cache errors
        }
    }

    /**
     * Attach lightweight per-dispatcher model listeners so policy/profile mutations automatically invalidate cache.
     */
    private function registerPolicyCacheListeners(): void
    {
        $dispatcher = PayrollPolicy::getEventDispatcher();
        if (! $dispatcher) {
            return;
        }

        $dispatcherId = spl_object_id($dispatcher);
        if (self::$policyListenerDispatcherId === $dispatcherId) {
            return;
        }

        self::$policyListenerDispatcherId = $dispatcherId;

        PayrollPolicy::saved(function (PayrollPolicy $policy): void {
            if ($policy->organization_id) {
                self::invalidateOrgPolicyCache((int) $policy->organization_id);
            }
        });
        PayrollPolicy::deleted(function (PayrollPolicy $policy): void {
            if ($policy->organization_id) {
                self::invalidateOrgPolicyCache((int) $policy->organization_id);
            }
        });

        PayrollGroup::saved(function (PayrollGroup $group): void {
            if ($group->organization_id) {
                self::invalidateOrgPolicyCache((int) $group->organization_id);
            }
        });
        PayrollGroup::deleted(function (PayrollGroup $group): void {
            if ($group->organization_id) {
                self::invalidateOrgPolicyCache((int) $group->organization_id);
            }
        });

        EmployeeCompensationProfile::saved(function (EmployeeCompensationProfile $profile): void {
            if ($profile->employee_id) {
                self::invalidateEmployeePolicyCache((int) $profile->employee_id);
            }
        });
        EmployeeCompensationProfile::deleted(function (EmployeeCompensationProfile $profile): void {
            if ($profile->employee_id) {
                self::invalidateEmployeePolicyCache((int) $profile->employee_id);
            }
        });
    }

    /**
     * Resolve effective PayrollPolicy for an employee (via PayrollGroup first, else organization default).
     * Cached in Redis/memory with versioned O(1) invalidation (Perf Task 8.2).
     */
    public function resolveEmployeePolicy(Employee $employee, ?string $dateStr = null): ?PayrollPolicy
    {
        $this->registerPolicyCacheListeners();

        $dateStr ??= Carbon::today()->toDateString();
        $orgId = $employee->organization_id ? (int) $employee->organization_id : 0;
        $orgVersion = $orgId > 0 ? (int) Cache::get("payroll_policy_v:org:{$orgId}", 0) : 0;
        $empVersion = (int) Cache::get("payroll_policy_v:emp:{$employee->id}", 0);
        $cacheKey = "emp_policy:{$employee->id}:o{$orgVersion}:e{$empVersion}:{$dateStr}";

        $cached = Cache::remember($cacheKey, 300, function () use ($employee, $dateStr) {
            $dateUpper = $this->dateUpperBound($dateStr);

            $profile = EmployeeCompensationProfile::with('payrollGroup.policy')
                ->where('employee_id', $employee->id)
                ->where('is_active', true)
                ->where('effective_from', '<=', $dateUpper)
                ->where(function ($q) use ($dateStr) {
                    $q->whereNull('effective_to')
                        ->orWhere('effective_to', '>=', $dateStr);
                })
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($profile?->payrollGroup?->policy) {
                return $profile->payrollGroup->policy;
            }

            if (! $employee->organization_id) {
                return false;
            }

            return PayrollPolicy::where('organization_id', $employee->organization_id)
                ->where('is_default', true)
                ->first() ?? false;
        });

        return $cached instanceof PayrollPolicy ? $cached : null;
    }

    private function resolveApprovedOvertimeMinutes(Employee $employee, string $dateStr, int $overtimeMinutes): int
    {
        if ($overtimeMinutes <= 0) {
            return 0;
        }

        $policy = $this->resolveEmployeePolicy($employee, $dateStr);
        $mode = $policy?->overtime_approval_mode ?? 'pre_approved_only';

        if ($mode === 'auto') {
            return $overtimeMinutes;
        }

        $approvedSum = (int) OvertimeRequest::where('employee_id', $employee->id)
            ->where('work_date', $dateStr)
            ->where('status', 'approved')
            ->selectRaw('COALESCE(SUM(COALESCE(approved_minutes, requested_minutes)), 0) as total_min')
            ->value('total_min');

        return min($overtimeMinutes, max(0, $approvedSum));
    }

    private function recordLateTelemetryAdjustment(
        Employee $employee,
        string $workDateStr,
        PayrollRun $lockedRun,
        Carbon $punchTime
    ): void {
        Log::warning("Late biometric telemetry punch blocked on locked period {$workDateStr} (Run {$lockedRun->run_code}) for employee #{$employee->id}");

        if ($employee->organization_id) {
            PayrollAdjustment::create([
                'organization_id' => $employee->organization_id,
                'employee_id' => $employee->id,
                'source_payroll_run_id' => $lockedRun->id,
                'adjustment_type' => 'earning',
                'code' => 'LATE_TELEMETRY_PUNCH',
                'description' => "Late camera punch at {$punchTime->format('Y-m-d H:i:s')} for locked date {$workDateStr} (Run {$lockedRun->run_code}). Review for retroactive adjustment.",
                'amount' => 0.00,
                'is_taxable' => true,
                'reference_date' => $workDateStr,
                'status' => 'pending',
            ]);
        }

        $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
        NotificationService::notifyRolesThrottled(
            "locked_punch:{$employee->id}:{$workDateStr}",
            300,
            ['super-admin', 'admin', 'hr-manager'],
            'Late Punch on Locked Payroll Period',
            "{$empName} scanned on {$workDateStr} (locked by {$lockedRun->run_code}). A pending payroll adjustment note was created.",
            'warning',
            'payroll',
            '#payroll',
            [
                'employee_id' => $employee->id,
                'work_date' => $workDateStr,
                'payroll_run_id' => $lockedRun->id,
            ]
        );
    }
}
