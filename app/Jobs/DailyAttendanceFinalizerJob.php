<?php

namespace App\Jobs;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveRequest;
use App\Services\AttendanceProcessingService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DailyAttendanceFinalizerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CHUNK_SIZE = 250;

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
        $dateUpper = DB::getDriverName() === 'sqlite' ? "{$dateStr} 23:59:59" : $dateStr;

        // 1. Pre-load existing attendance records for $dateStr (SARGable equality predicate)
        $existingRecords = AttendanceRecord::where('date', $dateStr)
            ->get(['id', 'employee_id', 'first_clock_in', 'status', 'locked_by_payroll_run_id'])
            ->keyBy('employee_id');

        // 2. Pre-load FINALIZED/PAID payroll runs & compensation group mappings once before chunking (Perf Task 8.2)
        $lockContext = $service->preloadDateLockContext($dateStr);

        // 3. Pre-load shift map, active shift assignments, and approved leaves in bulk (Perf Task 7.7 & 8.5)
        $shiftsMap = $service->getCachedShiftsMap();
        $activeShiftByOrg = [];
        foreach ($shiftsMap as $shiftItem) {
            if ($shiftItem->is_active && $shiftItem->organization_id && ! isset($activeShiftByOrg[(int) $shiftItem->organization_id])) {
                $activeShiftByOrg[(int) $shiftItem->organization_id] = $shiftItem->id;
            }
        }
        $globalActiveShiftId = $shiftsMap->first(fn ($s) => $s->is_active && $s->organization_id === null)?->id;

        $assignmentsByEmp = EmployeeShiftAssignment::where('effective_from', '<=', $dateUpper)
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $dateStr);
            })
            ->orderBy('effective_from', 'desc')
            ->orderBy('id', 'desc')
            ->get(['id', 'employee_id', 'shift_id', 'effective_from', 'effective_to', 'assigned_days'])
            ->groupBy('employee_id');

        $leavesByEmp = LeaveRequest::with('leaveType:id,name,is_paid')
            ->where('status', 'approved')
            ->where('start_date', '<=', $dateUpper)
            ->where('end_date', '>=', $dateStr)
            ->get()
            ->keyBy('employee_id');

        $punchedEmpIds = AttendancePunch::whereBetween('punch_time', [
            $this->date->copy()->subHours(12),
            $this->date->copy()->endOfDay()->addHours(12),
        ])
            ->distinct()
            ->pluck('employee_id')
            ->flip();

        // 4. Inclusive cohort: active, probation, and mid-period separated staff (SARGable date predicates)
        $cohortRows = Employee::query()
            ->where(function ($q) use ($dateStr) {
                $q->whereIn('employment_status', ['active', 'probation'])
                    ->orWhere(function ($sep) use ($dateStr) {
                        $sep->whereIn('employment_status', ['terminated', 'resigned'])
                            ->whereNotNull('date_of_leaving')
                            ->where('date_of_leaving', '>=', $dateStr);
                    });
            })
            ->where(function ($q) use ($dateUpper) {
                $q->whereNull('date_of_joining')
                    ->orWhere('date_of_joining', '<=', $dateUpper);
            })
            ->orderBy('id')
            ->get(['id', 'organization_id']);

        if ($cohortRows->isEmpty()) {
            return;
        }

        // 5. Fan out one Bus::batch() per organization with 250-employee FinalizeAttendanceChunkJob slices
        $groupedByOrg = $cohortRows->groupBy(fn ($row) => $row->organization_id ?? 'global');

        foreach ($groupedByOrg as $orgKey => $orgRows) {
            $orgId = $orgKey === 'global' ? null : (int) $orgKey;
            $totalEmployees = $orgRows->count();
            $chunkJobs = [];

            foreach ($orgRows->pluck('id')->chunk(self::CHUNK_SIZE) as $chunkIds) {
                $ids = $chunkIds->values()->all();

                $existingSkipIds = [];
                $chunkAssignments = [];
                $chunkLeaves = [];
                $chunkPunchedIds = [];

                foreach ($ids as $empId) {
                    $existing = $existingRecords->get($empId);
                    if ($existing && (! empty($existing->locked_by_payroll_run_id) || $existing->first_clock_in || $existing->status !== 'present')) {
                        $existingSkipIds[] = $empId;
                    }

                    $empAssigns = $assignmentsByEmp->get($empId);
                    if ($empAssigns && $empAssigns->isNotEmpty()) {
                        $chunkAssignments[$empId] = $empAssigns->map(static fn ($a): array => [
                            'id' => $a->id,
                            'shift_id' => $a->shift_id,
                            'effective_from' => $a->effective_from instanceof Carbon ? $a->effective_from->toDateString() : (string) $a->effective_from,
                            'effective_to' => $a->effective_to instanceof Carbon ? $a->effective_to->toDateString() : ($a->effective_to !== null ? (string) $a->effective_to : null),
                            'assigned_days' => $a->assigned_days,
                        ])->all();
                    }

                    $leave = $leavesByEmp->get($empId);
                    if ($leave) {
                        $chunkLeaves[$empId] = [
                            'day_portion' => $leave->day_portion ?? 'full_day',
                            'leave_type_name' => $leave->leaveType?->name ?? 'Leave',
                        ];
                    }

                    if ($punchedEmpIds->has($empId)) {
                        $chunkPunchedIds[] = $empId;
                    }
                }

                $chunkJobs[] = new FinalizeAttendanceChunkJob(
                    date: $dateStr,
                    employeeIds: $ids,
                    organizationId: $orgId,
                    preloadedContext: [
                        'existing_skip_ids' => $existingSkipIds,
                        'lock_context' => $lockContext,
                        'active_shift_by_org' => $activeShiftByOrg,
                        'global_active_shift_id' => $globalActiveShiftId,
                        'assignments_by_emp' => $chunkAssignments,
                        'leaves_by_emp' => $chunkLeaves,
                        'punched_emp_ids' => $chunkPunchedIds,
                    ],
                );
            }

            $batchName = sprintf(
                'daily-attendance-finalizer:%s:org-%s',
                $dateStr,
                $orgId ?? 'global'
            );

            Bus::batch($chunkJobs)
                ->name($batchName)
                ->allowFailures()
                ->finally(static function (Batch $batch) use ($dateStr, $orgId, $totalEmployees): void {
                    DailyAttendanceFinalizerJob::recordBatchSummary($batch, $dateStr, $orgId, $totalEmployees);
                })
                ->dispatch();
        }
    }

    /**
     * Record and broadcast a summary notification when an organization's nightly finalizer batch finishes.
     */
    public static function recordBatchSummary(Batch $batch, string $dateStr, ?int $orgId, int $totalEmployees): void
    {
        $hasFailures = $batch->hasFailures();
        $orgLabel = $orgId !== null ? "Organization #{$orgId}" : 'Global';

        $message = sprintf(
            'Daily attendance finalization for %s (%s, %d employees) finished: %d/%d chunk(s) processed, %d failed.',
            $dateStr,
            $orgLabel,
            $totalEmployees,
            $batch->processedJobs(),
            $batch->totalJobs,
            $batch->failedJobs
        );

        $meta = [
            'batch_id' => $batch->id,
            'date' => $dateStr,
            'organization_id' => $orgId,
            'total_employees' => $totalEmployees,
            'total_jobs' => $batch->totalJobs,
            'processed_jobs' => $batch->processedJobs(),
            'failed_jobs' => $batch->failedJobs,
        ];

        if ($hasFailures) {
            Log::warning("DailyAttendanceFinalizerJob: {$message}", $meta);
        } else {
            Log::info("DailyAttendanceFinalizerJob: {$message}", $meta);
        }

        try {
            NotificationService::notifyRoles(
                ['super-admin', 'admin', 'hr-manager'],
                $hasFailures ? 'Daily Attendance Finalization Completed with Failures' : 'Daily Attendance Finalization Completed',
                $message,
                $hasFailures ? 'warning' : 'info',
                'attendance',
                '#attendance',
                $meta
            );
        } catch (\Throwable $e) {
            Log::warning("DailyAttendanceFinalizerJob: Failed to send batch summary notification: {$e->getMessage()}");
        }
    }
}
