<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollPolicy;
use App\Models\Visit;
use App\Services\PayrollCycleService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use ResolvesTenantOrganization;

    /**
     * Daily attendance metrics report (Perf Task 7.5: SQL conditional aggregation).
     */
    public function dailyAttendance(Request $request): JsonResponse
    {
        $date = $request->query('date', Carbon::today()->toDateString());
        $departmentId = $request->query('department_id');
        $tenantOrgId = $this->resolveTenantOrganizationId($request);

        $recordsQuery = AttendanceRecord::with(['employee.department', 'employee.designation'])
            ->whereDate('date', $date);

        if ($tenantOrgId !== null) {
            $recordsQuery->whereHas('employee', fn ($q) => $q->where('organization_id', $tenantOrgId));
        }

        if ($departmentId) {
            $recordsQuery->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        $records = $recordsQuery->orderBy('id')->limit(500)->get();

        // SQL conditional aggregation for summary (Perf Task 7.5)
        $summaryQuery = AttendanceRecord::query()->whereDate('date', $date);
        if ($tenantOrgId !== null) {
            $summaryQuery->whereHas('employee', fn ($q) => $q->where('organization_id', $tenantOrgId));
        }
        if ($departmentId) {
            $summaryQuery->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        $agg = $summaryQuery->selectRaw("
            COUNT(CASE WHEN status IN ('present', 'late', 'early_out', 'late_and_early_out') THEN 1 END) as present_count,
            COUNT(CASE WHEN status IN ('late', 'late_and_early_out') THEN 1 END) as late_count,
            COUNT(CASE WHEN status IN ('early_out', 'late_and_early_out') THEN 1 END) as early_out_count,
            COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_count,
            COUNT(CASE WHEN status = 'half_day' THEN 1 END) as half_day_count,
            COUNT(CASE WHEN status = 'on_leave' THEN 1 END) as on_leave_count,
            COUNT(CASE WHEN status = 'holiday' THEN 1 END) as holiday_count
        ")->first();

        $empCountQuery = Employee::whereIn('employment_status', ['active', 'probation']);
        if ($tenantOrgId !== null) {
            $empCountQuery->where('organization_id', $tenantOrgId);
        }
        if ($departmentId) {
            $empCountQuery->where('department_id', $departmentId);
        }

        $deptQuery = Department::withCount([
            'employees' => fn ($q) => $q->whereIn('employment_status', ['active', 'probation']),
        ]);
        if ($tenantOrgId !== null) {
            $deptQuery->where('organization_id', $tenantOrgId);
        }
        $departments = $deptQuery->get();

        $summary = [
            'date' => $date,
            'total_employees' => $empCountQuery->count(),
            'present' => (int) ($agg->present_count ?? 0),
            'late' => (int) ($agg->late_count ?? 0),
            'early_out' => (int) ($agg->early_out_count ?? 0),
            'absent' => (int) ($agg->absent_count ?? 0),
            'half_day' => (int) ($agg->half_day_count ?? 0),
            'on_leave' => (int) ($agg->on_leave_count ?? 0),
            'holiday' => (int) ($agg->holiday_count ?? 0),
        ];

        return response()->json([
            'summary' => $summary,
            'departments' => $departments,
            'records' => $records,
        ]);
    }

    /**
     * Monthly / Cut-off attendance aggregation per employee.
     */
    public function monthlyAttendance(Request $request): JsonResponse
    {
        $month = (int) $request->query('month', Carbon::now()->month);
        $year = (int) $request->query('year', Carbon::now()->year);
        $tenantOrgId = $this->resolveTenantOrganizationId($request);

        if ($request->filled('from_date') && $request->filled('to_date')) {
            $startDate = Carbon::parse((string) $request->query('from_date'))->startOfDay();
            $endDate = Carbon::parse((string) $request->query('to_date'))->endOfDay();
        } elseif ($request->filled('cutoff_sequence')) {
            $cycleType = (string) $request->query('cycle_type', PayrollPolicy::CYCLE_BIMONTHLY);
            $seq = (int) $request->query('cutoff_sequence', 1);
            $policy = $tenantOrgId
                ? PayrollPolicy::where('organization_id', $tenantOrgId)->where('is_default', true)->first()
                : null;
            $resolved = app(PayrollCycleService::class)->resolvePeriod(
                $cycleType,
                $year,
                $month,
                $seq,
                $policy?->cutoff_1_end_day,
                $policy?->cutoff_2_end_day
            );
            $startDate = Carbon::parse($resolved['period_start'])->startOfDay();
            $endDate = Carbon::parse($resolved['period_end'])->endOfDay();
        } else {
            $startDate = Carbon::create($year, $month, 1)->startOfMonth();
            $endDate = $startDate->copy()->endOfMonth();
        }

        $empQuery = Employee::with('department')
            ->whereIn('employment_status', ['active', 'probation']);

        if ($tenantOrgId !== null) {
            $empQuery->where('organization_id', $tenantOrgId);
        }

        if ($request->filled('department_id')) {
            $empQuery->where('department_id', $request->query('department_id'));
        }

        $employees = $empQuery->orderBy('employee_code')->get();
        $employeeIds = $employees->pluck('id')->all();

        $aggregates = empty($employeeIds) ? collect() : AttendanceRecord::query()
            ->selectRaw("
                employee_id,
                COUNT(CASE WHEN status IN ('present', 'late', 'early_out', 'late_and_early_out') THEN 1 END) as days_present,
                COUNT(CASE WHEN status IN ('late', 'late_and_early_out') THEN 1 END) as days_late,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as days_absent,
                COUNT(CASE WHEN status = 'on_leave' THEN 1 END) as days_on_leave,
                SUM(total_work_hours) as total_work_hours,
                SUM(overtime_hours) as total_overtime_hours
            ")
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $data = $employees->map(function ($emp) use ($aggregates) {
            $agg = $aggregates->get($emp->id);

            return [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'employee_name' => $emp->name,
                'department' => $emp->department?->name ?? 'N/A',
                'days_present' => (int) ($agg->days_present ?? 0),
                'days_late' => (int) ($agg->days_late ?? 0),
                'days_absent' => (int) ($agg->days_absent ?? 0),
                'days_on_leave' => (int) ($agg->days_on_leave ?? 0),
                'total_work_hours' => round((float) ($agg->total_work_hours ?? 0), 2),
                'total_overtime_hours' => round((float) ($agg->total_overtime_hours ?? 0), 2),
            ];
        });

        return response()->json([
            'month' => $month,
            'year' => $year,
            'from_date' => $startDate->toDateString(),
            'to_date' => $endDate->toDateString(),
            'data' => $data,
        ]);
    }

    /**
     * Department-level attendance analytics summary.
     */
    public function departmentAttendance(Request $request): JsonResponse
    {
        $startDate = $request->filled('start_date')
            ? Carbon::parse((string) $request->query('start_date'))->toDateString()
            : Carbon::now()->startOfMonth()->toDateString();
        $endDate = $request->filled('end_date')
            ? Carbon::parse((string) $request->query('end_date'))->toDateString()
            : Carbon::now()->endOfMonth()->toDateString();

        $tenantOrgId = $this->resolveTenantOrganizationId($request);

        $departmentsQuery = Department::withCount([
            'employees' => fn ($q) => $q->whereIn('employment_status', ['active', 'probation']),
        ]);
        if ($tenantOrgId !== null) {
            $departmentsQuery->where('organization_id', $tenantOrgId);
        }
        $departments = $departmentsQuery->orderBy('name')->get();

        $deptStats = DB::table('attendance_records as ar')
            ->join('employees as e', 'e.id', '=', 'ar.employee_id')
            ->whereNull('e.deleted_at')
            ->whereIn('e.employment_status', ['active', 'probation'])
            ->whereBetween('ar.date', [$startDate, $endDate])
            ->when($tenantOrgId !== null, fn ($q) => $q->where('e.organization_id', $tenantOrgId))
            ->selectRaw("
                e.department_id,
                COUNT(CASE WHEN ar.status IN ('present', 'late', 'early_out', 'late_and_early_out') THEN 1 END) as present_days,
                COUNT(CASE WHEN ar.status IN ('late', 'late_and_early_out') THEN 1 END) as late_days,
                COUNT(CASE WHEN ar.status = 'absent' THEN 1 END) as absent_days,
                COUNT(CASE WHEN ar.status = 'on_leave' THEN 1 END) as leave_days,
                SUM(ar.total_work_hours) as total_work_hours,
                SUM(ar.overtime_hours) as total_overtime_hours
            ")
            ->groupBy('e.department_id')
            ->get()
            ->keyBy('department_id');

        $data = $departments->map(function ($dept) use ($deptStats) {
            $stat = $deptStats->get($dept->id);

            return [
                'department_id' => $dept->id,
                'department_name' => $dept->name,
                'department_code' => $dept->code,
                'employee_count' => (int) ($dept->employees_count ?? 0),
                'present_days' => (int) ($stat->present_days ?? 0),
                'late_days' => (int) ($stat->late_days ?? 0),
                'absent_days' => (int) ($stat->absent_days ?? 0),
                'leave_days' => (int) ($stat->leave_days ?? 0),
                'total_work_hours' => round((float) ($stat->total_work_hours ?? 0), 2),
                'total_overtime_hours' => round((float) ($stat->total_overtime_hours ?? 0), 2),
            ];
        });

        return response()->json([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'data' => $data,
        ]);
    }

    /**
     * Generalized export engine (CSV / PDF / JSON).
     */
    public function export(Request $request): StreamedResponse|JsonResponse
    {
        $type = $request->query('type', 'attendance');
        $format = $request->query('format', 'csv');
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        $departmentId = $request->query('department_id');

        if ($type === 'attendance') {
            $query = AttendanceRecord::with(['employee.department'])
                ->when($tenantOrgId !== null, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('organization_id', $tenantOrgId)))
                ->when($departmentId, fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('department_id', $departmentId)))
                ->when($request->filled('date'), fn ($q) => $q->whereDate('date', $request->query('date')))
                ->orderBy('date', 'desc')
                ->limit(500);

            if ($format === 'json') {
                return response()->json(['data' => $query->get()]);
            }

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="attendance_report_' . date('Y-m-d') . '.csv"',
            ];

            $callback = function () use ($query) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['Date', 'Employee Code', 'Employee Name', 'Department', 'Clock In', 'Clock Out', 'Status', 'Work Hours', 'Overtime']);

                foreach ($query->cursor() as $r) {
                    $dateVal = $r->date instanceof \DateTimeInterface ? $r->date->format('Y-m-d') : $r->date;
                    $firstClockIn = $r->first_clock_in instanceof \DateTimeInterface ? $r->first_clock_in->format('H:i:s') : $r->first_clock_in;
                    $lastClockOut = $r->last_clock_out instanceof \DateTimeInterface ? $r->last_clock_out->format('H:i:s') : $r->last_clock_out;

                    fputcsv($handle, \App\Support\CsvSanitizer::sanitizeRow([
                        $dateVal,
                        $r->employee?->employee_code,
                        $r->employee?->name,
                        $r->employee?->department?->name,
                        $firstClockIn,
                        $lastClockOut,
                        $r->status,
                        $r->total_work_hours,
                        $r->overtime_hours,
                    ]));
                }
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        if ($type === 'visitors') {
            $query = Visit::with(['visitor', 'host'])
                ->when($tenantOrgId !== null, fn ($q) => $q->whereHas('visitor', fn ($vq) => $vq->where('organization_id', $tenantOrgId)))
                ->orderBy('created_at', 'desc')
                ->limit(500);

            if ($format === 'json') {
                return response()->json(['data' => $query->get()]);
            }

            $headers = [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="visitors_report_' . date('Y-m-d') . '.csv"',
            ];

            $callback = function () use ($query) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, ['Date', 'Visitor Name', 'Company', 'Host Employee', 'Purpose', 'Check In', 'Check Out', 'Badge', 'Status']);

                foreach ($query->cursor() as $v) {
                    fputcsv($handle, \App\Support\CsvSanitizer::sanitizeRow([
                        $v->created_at?->format('Y-m-d'),
                        $v->visitor?->name,
                        $v->visitor?->company,
                        $v->host?->name,
                        $v->purpose,
                        $v->check_in_time?->format('H:i:s'),
                        $v->check_out_time?->format('H:i:s'),
                        $v->badge_number,
                        $v->status,
                    ]));
                }
                fclose($handle);
            };

            return response()->stream($callback, 200, $headers);
        }

        return response()->json(['message' => 'Report exported.']);
    }
}
