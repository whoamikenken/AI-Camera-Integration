<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollPolicy;
use App\Services\PayrollCycleService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollExportController extends Controller
{
    use ResolvesTenantOrganization;
    public function __construct(private readonly PayrollCycleService $cycleService)
    {
    }

    /**
     * Attendance summary by payroll cycle / cut-off (JSON API).
     */
    public function attendanceSummary(Request $request): JsonResponse
    {
        $resolved = $this->resolveQueryPeriod($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        ['start' => $startDate, 'end' => $endDate, 'meta' => $meta] = $resolved;

        $employees = $this->eligibleEmployeesQuery($request, $startDate, $endDate)->get();
        $aggregates = $this->fetchAttendanceAggregates($startDate, $endDate);
        $unpaidLeavesByEmp = $this->fetchUnpaidLeaveDays($startDate, $endDate, $employees->pluck('id')->all());

        $rows = [];
        foreach ($employees as $emp) {
            $rows[] = $this->formatEmployeeRow(
                $emp,
                $aggregates->get($emp->id),
                $startDate,
                $endDate,
                (float) ($unpaidLeavesByEmp[$emp->id] ?? 0)
            );
        }

        return response()->json([
            'success' => true,
            'month' => $meta['month'],
            'year' => $meta['year'],
            'cycle_type' => $meta['cycle_type'],
            'cutoff_sequence' => $meta['cutoff_sequence'],
            'period_start' => $startDate->toDateString(),
            'period_end' => $endDate->toDateString(),
            'total_days' => (int) $startDate->diffInDays($endDate) + 1,
            'period' => $meta['label'],
            'clamped' => $meta['clamped'],
            'clamped_note' => $meta['clamped_note'],
            'total_employees' => count($rows),
            'data' => $rows,
        ]);
    }

    /**
     * Standardized payroll export endpoint (backwards-compatible with ?month=&year=&format=,
     * extended with optional cycle_type, cutoff_sequence, cutoff_1_end_day, cutoff_2_end_day,
     * payroll_policy_id, from_date, to_date).
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $resolved = $this->resolveQueryPeriod($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        ['start' => $startDate, 'end' => $endDate, 'meta' => $meta] = $resolved;
        $format = $request->query('format', 'json');

        $aggregates = $this->fetchAttendanceAggregates($startDate, $endDate);
        $fileSlug = $meta['cycle_type'] === PayrollPolicy::CYCLE_BIMONTHLY
            ? sprintf('%04d_%02d_c%d', $meta['year'], $meta['month'], $meta['cutoff_sequence'])
            : $startDate->format('Y_m');

        if ($format === 'json') {
            $employeeIds = $this->eligibleEmployeesBaseQuery($request, $startDate, $endDate)
                ->pluck('id')
                ->all();
            $totalEmployees = count($employeeIds);
            $unpaidLeavesByEmp = $this->fetchUnpaidLeaveDays($startDate, $endDate, $employeeIds);

            $headers = [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="payroll_export_' . $fileSlug . '.json"',
            ];

            $callback = function () use ($request, $startDate, $endDate, $meta, $aggregates, $unpaidLeavesByEmp, $totalEmployees) {
                $handle = fopen('php://output', 'w');

                $headerPayload = [
                    'month' => $meta['month'],
                    'year' => $meta['year'],
                    'cycle_type' => $meta['cycle_type'],
                    'cutoff_sequence' => $meta['cutoff_sequence'],
                    'period_start' => $startDate->toDateString(),
                    'period_end' => $endDate->toDateString(),
                    'total_days' => (int) $startDate->diffInDays($endDate) + 1,
                    'period' => $meta['label'],
                    'clamped' => $meta['clamped'],
                    'clamped_note' => $meta['clamped_note'],
                    'total_employees' => $totalEmployees,
                ];

                $prefix = substr(json_encode($headerPayload), 0, -1) . ',"data":[';
                fwrite($handle, $prefix);

                if ($totalEmployees > 0) {
                    $query = $this->eligibleEmployeesQuery($request, $startDate, $endDate);

                    $first = true;
                    foreach ($query->lazy(250) as $emp) {
                        if (! $first) {
                            fwrite($handle, ',');
                        }

                        $record = $this->formatEmployeeRow(
                            $emp,
                            $aggregates->get($emp->id),
                            $startDate,
                            $endDate,
                            (float) ($unpaidLeavesByEmp[$emp->id] ?? 0)
                        );
                        fwrite($handle, json_encode($record));
                        $first = false;
                    }
                }

                fwrite($handle, ']}');
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        $unpaidLeavesByEmp = $this->fetchUnpaidLeaveDays($startDate, $endDate);

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"payroll_export_{$fileSlug}.csv\"",
        ];

        $callback = function () use ($request, $startDate, $endDate, $aggregates, $unpaidLeavesByEmp) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Employee Code',
                'Employee Name',
                'Department',
                'Designation',
                'Period Start',
                'Period End',
                'Present Days',
                'Half Days',
                'Leave Days',
                'Absent Days',
                'Payable Days',
                'Total Work Hours',
                'Overtime Hours',
                'Late Minutes',
                'Early Out Minutes',
                'Holiday Days',
                'Unpaid Leave Days',
            ]);

            $employees = $this->eligibleEmployeesQuery($request, $startDate, $endDate);

            foreach ($employees->lazy(250) as $emp) {
                $row = $this->formatEmployeeRow(
                    $emp,
                    $aggregates->get($emp->id),
                    $startDate,
                    $endDate,
                    (float) ($unpaidLeavesByEmp[$emp->id] ?? 0)
                );

                fputcsv($handle, \App\Support\CsvSanitizer::sanitizeRow([
                    $row['employee_code'],
                    $row['employee_name'],
                    $row['department'],
                    $row['designation'],
                    $row['period_start'],
                    $row['period_end'],
                    $row['present_days'],
                    $row['half_days'],
                    $row['leave_days'],
                    $row['absent_days'],
                    $row['payable_days'],
                    $row['total_work_hours'],
                    $row['overtime_hours'],
                    $row['late_minutes'],
                    $row['early_out_minutes'],
                    $row['holiday_days'],
                    $row['unpaid_leave_days'],
                ]));
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Resolve period boundaries from explicit from_date/to_date, payroll_policy_id, or cycle_type params.
     * Defaults to fixed calendar month when cycle_type is omitted (100% backwards-compatible).
     *
     * @return array{start: Carbon, end: Carbon, meta: array<string, mixed>}|JsonResponse
     */
    private function resolveQueryPeriod(Request $request): array|JsonResponse
    {
        $month = (int) $request->query('month', Carbon::now()->month);
        $year = (int) $request->query('year', Carbon::now()->year);

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $start = Carbon::parse((string) $request->query('from_date'))->startOfDay();
            $end = Carbon::parse((string) $request->query('to_date'))->endOfDay();
            if ($end->lt($start)) {
                return response()->json([
                    'message' => 'to_date must be on or after from_date.',
                    'errors' => ['to_date' => ['to_date must be on or after from_date.']],
                ], 422);
            }

            return [
                'start' => $start,
                'end' => $end,
                'meta' => [
                    'month' => $start->month,
                    'year' => $start->year,
                    'cycle_type' => (string) $request->query('cycle_type', 'custom'),
                    'cutoff_sequence' => (int) $request->query('cutoff_sequence', 0),
                    'label' => $start->format('M j, Y') . ' – ' . $end->format('M j, Y'),
                    'clamped' => false,
                    'clamped_note' => null,
                ],
            ];
        }

        $policy = null;
        if ($request->filled('payroll_policy_id')) {
            $policy = PayrollPolicy::find((int) $request->query('payroll_policy_id'));
        }

        $cycleType = $request->filled('cycle_type')
            ? (string) $request->query('cycle_type')
            : ($policy?->cycle_type ?? PayrollPolicy::CYCLE_MONTHLY);

        if ($cycleType === PayrollPolicy::CYCLE_BIMONTHLY) {
            if (! $policy && $request->user()?->organization_id) {
                $policy = PayrollPolicy::where('organization_id', $request->user()->organization_id)
                    ->where('is_default', true)
                    ->first();
            }

            $cutoffSeq = (int) $request->query('cutoff_sequence', 1);
            $d1 = $request->filled('cutoff_1_end_day')
                ? (int) $request->query('cutoff_1_end_day')
                : ($policy?->cutoff_1_end_day ?? 15);
            $d2 = $request->filled('cutoff_2_end_day')
                ? (int) $request->query('cutoff_2_end_day')
                : ($policy?->cutoff_2_end_day ?? 31);

            try {
                $resolved = $this->cycleService->resolvePeriod(
                    PayrollPolicy::CYCLE_BIMONTHLY,
                    $year,
                    $month,
                    $cutoffSeq,
                    $d1,
                    $d2,
                    $policy?->pay_day_1,
                    $policy?->pay_day_2
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['cycle_type' => [$e->getMessage()]],
                ], 422);
            }

            return [
                'start' => Carbon::parse($resolved['period_start'])->startOfDay(),
                'end' => Carbon::parse($resolved['period_end'])->endOfDay(),
                'meta' => $resolved,
            ];
        }

        $resolved = $this->cycleService->resolvePeriod(PayrollPolicy::CYCLE_MONTHLY, $year, $month, 0);

        return [
            'start' => Carbon::parse($resolved['period_start'])->startOfDay(),
            'end' => Carbon::parse($resolved['period_end'])->endOfDay(),
            'meta' => $resolved,
        ];
    }

    private function fetchAttendanceAggregates(Carbon $startDate, Carbon $endDate)
    {
        $startStr = $startDate->toDateString();
        $endExclusiveStr = $endDate->copy()->addDay()->toDateString();

        return AttendanceRecord::query()
            ->selectRaw("
                employee_id,
                COUNT(CASE WHEN status IN ('present', 'late', 'early_out', 'late_and_early_out') THEN 1 END) as days_present,
                COUNT(CASE WHEN status = 'half_day' THEN 1 END) as days_half_day,
                COUNT(CASE WHEN status = 'on_leave' THEN 1 END) as days_on_leave,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as days_absent,
                COUNT(CASE WHEN status = 'holiday' THEN 1 END) as days_holiday,
                SUM(total_work_hours) as total_work_hours,
                SUM(overtime_hours) as total_overtime_hours,
                SUM(late_minutes) as total_late_minutes,
                SUM(early_out_minutes) as total_early_out_minutes,
                SUM(undertime_minutes) as total_undertime_minutes,
                SUM(night_diff_minutes) as total_night_diff_minutes
            ")
            ->where('date', '>=', $startStr)
            ->where('date', '<', $endExclusiveStr)
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');
    }

    /**
     * Count on_leave AttendanceRecord days backed by approved unpaid leave types (leave_types.is_paid = false)
     * so unpaid leaves are excluded from payable_days.
     *
     * @param  array<int, int>|null  $employeeIds
     * @return array<int, float>
     */
    private function fetchUnpaidLeaveDays(Carbon $startDate, Carbon $endDate, ?array $employeeIds = null): array
    {
        if ($employeeIds !== null && empty($employeeIds)) {
            return [];
        }

        $startStr = $startDate->toDateString();
        $endExclusiveStr = $endDate->copy()->addDay()->toDateString();

        $onLeaveRows = collect();
        if ($employeeIds !== null) {
            foreach (array_chunk($employeeIds, 500) as $empChunk) {
                $chunkRows = AttendanceRecord::query()
                    ->whereIn('employee_id', $empChunk)
                    ->where('status', 'on_leave')
                    ->where('date', '>=', $startStr)
                    ->where('date', '<', $endExclusiveStr)
                    ->get(['employee_id', 'date']);
                $onLeaveRows = $onLeaveRows->concat($chunkRows);
            }
        } else {
            $onLeaveRows = AttendanceRecord::query()
                ->where('status', 'on_leave')
                ->where('date', '>=', $startStr)
                ->where('date', '<', $endExclusiveStr)
                ->get(['employee_id', 'date']);
        }

        $onLeaveRecords = $onLeaveRows->groupBy('employee_id');

        if ($onLeaveRecords->isEmpty()) {
            return [];
        }

        $unpaidLeaveRows = collect();
        foreach (array_chunk($onLeaveRecords->keys()->all(), 500) as $empChunk) {
            $chunkLeaves = LeaveRequest::query()
                ->whereIn('employee_id', $empChunk)
                ->where('status', 'approved')
                ->where('start_date', '<', $endExclusiveStr)
                ->where('end_date', '>=', $startStr)
                ->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
                ->get(['id', 'employee_id', 'start_date', 'end_date', 'day_portion']);
            $unpaidLeaveRows = $unpaidLeaveRows->concat($chunkLeaves);
        }

        $unpaidLeaves = $unpaidLeaveRows->groupBy('employee_id');

        if ($unpaidLeaves->isEmpty()) {
            return [];
        }

        $result = [];
        foreach ($onLeaveRecords as $empId => $records) {
            /** @var Collection<int, LeaveRequest> $empUnpaidLeaves */
            $empUnpaidLeaves = $unpaidLeaves->get($empId, collect());
            if ($empUnpaidLeaves->isEmpty()) {
                continue;
            }

            $unpaidCount = 0.0;
            foreach ($records as $record) {
                $recDate = $record->date instanceof Carbon
                    ? $record->date->toDateString()
                    : Carbon::parse($record->date)->toDateString();

                $matchingLeave = $empUnpaidLeaves->first(function (LeaveRequest $lr) use ($recDate) {
                    $from = $lr->start_date instanceof Carbon ? $lr->start_date->toDateString() : Carbon::parse($lr->start_date)->toDateString();
                    $to = $lr->end_date instanceof Carbon ? $lr->end_date->toDateString() : Carbon::parse($lr->end_date)->toDateString();

                    return $recDate >= $from && $recDate <= $to;
                });

                if ($matchingLeave) {
                    $portion = $matchingLeave->day_portion ?? 'full_day';
                    $unpaidCount += in_array($portion, ['first_half', 'second_half'], true) ? 0.5 : 1.0;
                }
            }

            $result[(int) $empId] = $unpaidCount;
        }

        return $result;
    }

    private function eligibleEmployeesBaseQuery(Request $request, Carbon $startDate, Carbon $endDate)
    {
        $startStr = $startDate->toDateString();
        $endExclusiveStr = $endDate->copy()->addDay()->toDateString();

        $query = Employee::query()
            ->where(function ($q) use ($startStr) {
                $q->whereIn('employment_status', ['active', 'probation'])
                    ->orWhere(function ($sep) use ($startStr) {
                        $sep->whereIn('employment_status', ['resigned', 'terminated'])
                            ->whereNotNull('date_of_leaving')
                            ->where('date_of_leaving', '>=', $startStr);
                    });
            })
            ->where(function ($q) use ($endExclusiveStr) {
                $q->whereNull('date_of_joining')
                    ->orWhere('date_of_joining', '<', $endExclusiveStr);
            });

        $this->scopeQueryToTenant($query, $request);

        return $query;
    }

    private function eligibleEmployeesQuery(Request $request, Carbon $startDate, Carbon $endDate)
    {
        return $this->eligibleEmployeesBaseQuery($request, $startDate, $endDate)
            ->select([
                'id',
                'employee_code',
                'first_name',
                'last_name',
                'department_id',
                'designation_id',
            ])
            ->with([
                'department:id,name',
                'designation:id,name',
            ])
            ->orderBy('employee_code')
            ->orderBy('id');
    }

    private function formatEmployeeRow(Employee $emp, mixed $agg, Carbon $startDate, Carbon $endDate, float $unpaidLeaveDays = 0.0): array
    {
        $presentDays = (int) ($agg->days_present ?? 0);
        $halfDays = (int) ($agg->days_half_day ?? 0);
        $leaveDays = (int) ($agg->days_on_leave ?? 0);
        $absentDays = (int) ($agg->days_absent ?? 0);
        $holidayDays = (int) ($agg->days_holiday ?? 0);
        $paidLeaveDays = max(0.0, (float) $leaveDays - $unpaidLeaveDays);
        $totalHours = round((float) ($agg->total_work_hours ?? 0), 2);
        $overtimeHours = round((float) ($agg->total_overtime_hours ?? 0), 2);
        $lateMinutes = (int) ($agg->total_late_minutes ?? 0);
        $earlyOutMinutes = (int) ($agg->total_early_out_minutes ?? 0);
        $undertimeMinutes = (int) ($agg->total_undertime_minutes ?? 0);
        $nightDiffMinutes = (int) ($agg->total_night_diff_minutes ?? 0);
        $nightDiffHours = round($nightDiffMinutes / 60.0, 2, PHP_ROUND_HALF_UP);
        $payableDays = $presentDays + ($halfDays * 0.5) + $paidLeaveDays + $holidayDays;

        return [
            'employee_id' => $emp->id,
            'employee_code' => $emp->employee_code,
            'employee_name' => $emp->name,
            'department' => $emp->department?->name ?? 'General',
            'designation' => $emp->designation?->name ?? 'Staff',
            'month' => $startDate->format('Y-m'),
            'period_start' => $startDate->toDateString(),
            'period_end' => $endDate->toDateString(),
            'present_days' => $presentDays,
            'half_days' => $halfDays,
            'leave_days' => $leaveDays,
            'paid_leave_days' => $paidLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'holiday_days' => $holidayDays,
            'absent_days' => $absentDays,
            'payable_days' => $payableDays,
            'total_work_hours' => $totalHours,
            'overtime_hours' => $overtimeHours,
            'late_minutes' => $lateMinutes,
            'undertime_minutes' => $undertimeMinutes,
            'night_diff_minutes' => $nightDiffMinutes,
            'night_diff_hours' => $nightDiffHours,
            'early_out_minutes' => $earlyOutMinutes,
        ];
    }
}
