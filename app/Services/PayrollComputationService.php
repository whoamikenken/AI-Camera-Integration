<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Events\PayrollRunProgressUpdated;
use App\Jobs\GeneratePayslipPdfJob;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\EmployeePayComponent;
use App\Models\EmployeeShiftAssignment;
use App\Models\LeaveRequest;
use App\Models\Organization;
use App\Models\OvertimeRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StatutoryContributionTable;
use App\Models\TaxBracket;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PayrollComputationService
{
    public function __construct(
        private readonly AttendanceProcessingService $attendanceService,
        private readonly PayslipPdfService $payslipPdfService
    ) {}

    public function round4(float $value): float
    {
        return round($value, 4, PHP_ROUND_HALF_UP);
    }

    public function round2(float $value): float
    {
        return round($value, 2, PHP_ROUND_HALF_UP);
    }

    /**
     * Compute all eligible employee items for a PayrollRun.
     *
     * @param  callable(int $processed, int $total): void|null  $progressCallback
     */
    public function computeRun(PayrollRun $run, ?callable $progressCallback = null): PayrollRun
    {
        $run->loadMissing(['organization', 'policy', 'group']);
        $policy = $run->policy ?? PayrollPolicy::where('organization_id', $run->organization_id)
            ->where('is_default', true)
            ->firstOrFail();

        $periodStart = CarbonImmutable::parse($run->period_start)->startOfDay();
        $periodEnd = CarbonImmutable::parse($run->period_end)->startOfDay();
        $startStr = $periodStart->toDateString();
        $endStr = $periodEnd->toDateString();
        $endExclusiveStr = $periodEnd->addDay()->toDateString();
        $totalPeriodDays = (int) $periodStart->diffInDays($periodEnd) + 1;

        $policySnapshot = $this->buildPolicySnapshot($policy);

        // Eligible employees: active/probation or mid-period separated, within tenure, with active compensation profile
        $employeesQuery = Employee::with(['department:id,name', 'designation:id,name'])
            ->where('organization_id', $run->organization_id)
            ->where(function ($q) use ($startStr) {
                $q->whereIn('employment_status', ['active', 'probation'])
                    ->orWhere(function ($sep) use ($startStr) {
                        $sep->whereIn('employment_status', ['terminated', 'resigned'])
                            ->whereNotNull('date_of_leaving')
                            ->where('date_of_leaving', '>=', $startStr);
                    });
            })
            ->where(function ($q) use ($endExclusiveStr) {
                $q->whereNull('date_of_joining')
                    ->orWhere('date_of_joining', '<', $endExclusiveStr);
            })
            ->orderBy('employee_code');

        $allEmployees = $employeesQuery->get();
        $empIds = $allEmployees->pluck('id')->all();

        // Preload compensation profiles active during [period_start, period_end]
        $profilesByEmp = EmployeeCompensationProfile::whereIn('employee_id', $empIds)
            ->where('is_active', true)
            ->where('effective_from', '<', $endExclusiveStr)
            ->where(function ($q) use ($startStr) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $startStr);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->groupBy('employee_id');

        $eligible = [];
        foreach ($allEmployees as $emp) {
            /** @var EmployeeCompensationProfile|null $profile */
            $profile = $profilesByEmp->get($emp->id)?->first();
            if (! $profile) {
                continue;
            }
            if ($run->payroll_group_id !== null && (int) $profile->payroll_group_id !== (int) $run->payroll_group_id) {
                continue;
            }
            $eligible[] = [$emp, $profile];
        }

        $totalEmployees = count($eligible);
        $eligibleEmpIds = array_map(fn ($pair) => $pair[0]->id, $eligible);

        // Preload attendance records, approved OT requests, approved leaves, shift assignments, pay components, adjustments, statutory & tax tables
        $recordsByEmp = AttendanceRecord::whereIn('employee_id', $eligibleEmpIds)
            ->where('date', '>=', $startStr)
            ->where('date', '<', $endExclusiveStr)
            ->get()
            ->groupBy('employee_id');

        $approvedOtByEmp = OvertimeRequest::whereIn('employee_id', $eligibleEmpIds)
            ->where('status', 'approved')
            ->where('work_date', '>=', $startStr)
            ->where('work_date', '<', $endExclusiveStr)
            ->get()
            ->groupBy('employee_id');

        $approvedLeavesByEmp = LeaveRequest::with('leaveType:id,is_paid')
            ->whereIn('employee_id', $eligibleEmpIds)
            ->where('status', 'approved')
            ->where('start_date', '<', $endExclusiveStr)
            ->where('end_date', '>=', $startStr)
            ->get()
            ->groupBy('employee_id');

        $assignmentsByEmp = EmployeeShiftAssignment::whereIn('employee_id', $eligibleEmpIds)
            ->where('effective_from', '<', $endExclusiveStr)
            ->where(function ($q) use ($startStr) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $startStr);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->groupBy('employee_id');

        $empComponentsByEmp = EmployeePayComponent::with('payComponent')
            ->whereIn('employee_id', $eligibleEmpIds)
            ->where('is_active', true)
            ->where('effective_from', '<', $endExclusiveStr)
            ->where(function ($q) use ($startStr) {
                $q->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $startStr);
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id');

        $pendingAdjustmentsByEmp = PayrollAdjustment::where('organization_id', $run->organization_id)
            ->whereIn('employee_id', $eligibleEmpIds)
            ->where('status', 'pending')
            ->where(function ($q) use ($run) {
                $q->whereNull('target_payroll_run_id')
                    ->orWhere('target_payroll_run_id', $run->id);
            })
            ->orderBy('id')
            ->get()
            ->groupBy('employee_id');

        $statutoryRows = $this->loadEffectiveStatutoryRows($run->organization_id, $endStr);
        $taxFrequency = $run->cycle_type === 'transition'
            ? ($totalPeriodDays <= 16 ? 'bi-monthly' : 'monthly')
            : $run->cycle_type;
        $taxBrackets = $this->loadEffectiveTaxBrackets($run->organization_id, (string) $policy->tax_regime, $taxFrequency, $endStr);

        $totalGross = 0.0;
        $totalDeductions = 0.0;
        $totalNet = 0.0;
        $blockingAnomaliesTotal = 0;

        DB::transaction(function () use (
            $run,
            $policy,
            $policySnapshot,
            $periodStart,
            $periodEnd,
            $totalPeriodDays,
            $eligible,
            $eligibleEmpIds,
            $totalEmployees,
            $recordsByEmp,
            $approvedOtByEmp,
            $approvedLeavesByEmp,
            $assignmentsByEmp,
            $empComponentsByEmp,
            $pendingAdjustmentsByEmp,
            $statutoryRows,
            $taxBrackets,
            $progressCallback,
            &$totalGross,
            &$totalDeductions,
            &$totalNet,
            &$blockingAnomaliesTotal
        ) {
            // Remove stale items for employees no longer in eligible list
            PayrollItem::where('payroll_run_id', $run->id)
                ->when(! empty($eligibleEmpIds), fn ($q) => $q->whereNotIn('employee_id', $eligibleEmpIds))
                ->delete();

            $processed = 0;
            foreach ($eligible as [$employee, $profile]) {
                $result = $this->computeEmployeeItem(
                    $run,
                    $policy,
                    $policySnapshot,
                    $employee,
                    $profile,
                    $periodStart,
                    $periodEnd,
                    $totalPeriodDays,
                    $recordsByEmp->get($employee->id, collect()),
                    $approvedOtByEmp->get($employee->id, collect()),
                    $approvedLeavesByEmp->get($employee->id, collect()),
                    $assignmentsByEmp->get($employee->id, collect()),
                    $empComponentsByEmp->get($employee->id, collect()),
                    $pendingAdjustmentsByEmp->get($employee->id, collect()),
                    $statutoryRows,
                    $taxBrackets
                );

                $totalGross = $this->round2($totalGross + $result['item']->gross_pay);
                $totalDeductions = $this->round2($totalDeductions + $result['item']->total_deductions);
                $totalNet = $this->round2($totalNet + $result['item']->net_pay);
                $blockingAnomaliesTotal += $result['blocking_anomalies'];

                $processed++;
                if ($progressCallback) {
                    $progressCallback($processed, $totalEmployees);
                }
            }

            $run->update([
                'status' => PayrollRun::STATUS_COMPUTED,
                'total_employees' => $totalEmployees,
                'total_gross_pay' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net_pay' => $totalNet,
                'blocking_anomalies_count' => $blockingAnomaliesTotal,
                'policy_snapshot' => $policySnapshot,
                'computed_at' => now(),
            ]);
        });

        $freshRun = $run->fresh(['policy', 'group']);

        try {
            event(new PayrollRunProgressUpdated(
                $freshRun->id,
                $freshRun->status,
                $totalEmployees,
                $totalEmployees,
                100.0,
                $blockingAnomaliesTotal
            ));
        } catch (\Throwable) {
            // Broadcast failures should never fail computation
        }

        return $freshRun;
    }

    /**
     * Validate that a payroll run is eligible to be finalized.
     *
     * @throws ValidationException
     */
    public function assertCanFinalize(PayrollRun $run): void
    {
        if ($run->status !== PayrollRun::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'status' => ["Payroll run must be APPROVED before finalization (current status: {$run->status})."],
            ]);
        }

        $run->loadMissing('policy');
        $policy = $run->policy;
        if (($policy?->incomplete_punch_policy ?? 'block_run') === 'block_run' && $run->blocking_anomalies_count > 0) {
            throw ValidationException::withMessages([
                'blocking_anomalies_count' => [
                    "Cannot finalize payroll run with {$run->blocking_anomalies_count} unresolved attendance anomaly(ies). Resolve incomplete punches first.",
                ],
            ]);
        }
    }

    /**
     * Finalize an APPROVED payroll run:
     * - Pre-aggregate YTD summaries in one grouped SQL query outside the transaction
     * - Lock attendance_records, mark adjustments applied, decrement loan balances, lock items, and bulk-insert immutable payslips in a tight DB transaction
     * - Fan out PDF generation (GeneratePayslipPdfJob) and bulk employee notifications outside the transaction
     */
    public function finalizeRun(PayrollRun $run, User $actor): PayrollRun
    {
        $this->assertCanFinalize($run);

        $run->loadMissing([
            'policy',
            'organization:id,name,address,logo',
            'items.employee:id,organization_id,user_id,department_id,designation_id,employee_code,first_name,last_name',
            'items.employee.department:id,name',
            'items.employee.designation:id,name',
            'items.compensationProfile:id,currency,tax_status,payment_method,bank_name,bank_account_last4',
            'items.lines',
        ]);

        $periodEndCarbon = Carbon::parse($run->period_end);
        $startStr = Carbon::parse($run->period_start)->toDateString();
        $endStr = $periodEndCarbon->toDateString();
        $endExclusiveStr = $periodEndCarbon->copy()->addDay()->toDateString();
        $ym = $periodEndCarbon->format('Ym');
        $ytdYear = $periodEndCarbon->year;

        $employeeIds = $run->items->pluck('employee_id')->unique()->values()->all();
        $employeesById = $run->items->pluck('employee')->filter()->keyBy('id');

        // Pre-aggregate prior finalized/paid YTD totals in a single grouped query before opening the write transaction
        $priorYtdByEmp = $this->preloadYtdSummaries($employeeIds, $ytdYear, $endStr, $run->id);

        /** @var Collection<int, Payslip> $issuedPayslips */
        $issuedPayslips = collect();

        DB::transaction(function () use ($run, $actor, $startStr, $endStr, $endExclusiveStr, $ym, $employeeIds, $priorYtdByEmp, &$issuedPayslips) {
            // 1. Lock attendance_records for [period_start, period_end] of processed employees
            if (! empty($employeeIds)) {
                foreach (array_chunk($employeeIds, 500) as $empChunk) {
                    AttendanceRecord::whereIn('employee_id', $empChunk)
                        ->where('date', '>=', $startStr)
                        ->where('date', '<', $endExclusiveStr)
                        ->update(['locked_by_payroll_run_id' => $run->id]);
                }

                // 2. Mark applied payroll_adjustments that were actually included in this run's computed lines
                $snapshotAdjIds = [];
                $hasSnapshotTracking = false;
                foreach ($run->items as $item) {
                    $snap = is_array($item->attendance_snapshot) ? $item->attendance_snapshot : [];
                    if (array_key_exists('included_adjustment_ids', $snap)) {
                        $hasSnapshotTracking = true;
                        foreach ((array) $snap['included_adjustment_ids'] as $adjId) {
                            $snapshotAdjIds[] = (int) $adjId;
                        }
                    }
                }
                $snapshotAdjIds = array_values(array_unique(array_filter($snapshotAdjIds)));

                if ($hasSnapshotTracking) {
                    foreach (array_chunk($snapshotAdjIds, 500) as $adjChunk) {
                        PayrollAdjustment::where('organization_id', $run->organization_id)
                            ->whereIn('id', $adjChunk)
                            ->where('status', 'pending')
                            ->where('amount', '>', 0)
                            ->update([
                                'status' => 'applied',
                                'target_payroll_run_id' => $run->id,
                            ]);
                    }
                } else {
                    $includedCodesByEmp = [];
                    foreach ($run->items as $item) {
                        $codes = $item->lines
                            ->whereNull('pay_component_id')
                            ->whereNull('employee_pay_component_id')
                            ->pluck('code')
                            ->all();
                        if (! empty($codes)) {
                            $includedCodesByEmp[$item->employee_id] = array_values(array_unique($codes));
                        }
                    }

                    $matchingAdjIds = [];
                    foreach (array_chunk($employeeIds, 500) as $empChunk) {
                        $candidateAdjs = PayrollAdjustment::where('organization_id', $run->organization_id)
                            ->whereIn('employee_id', $empChunk)
                            ->where('status', 'pending')
                            ->where('amount', '>', 0)
                            ->where(function ($q) use ($run) {
                                $q->whereNull('target_payroll_run_id')
                                    ->orWhere('target_payroll_run_id', $run->id);
                            })
                            ->when($run->computed_at, fn ($q) => $q->where('created_at', '<=', $run->computed_at))
                            ->get(['id', 'employee_id', 'code']);

                        foreach ($candidateAdjs as $adj) {
                            if (in_array($adj->code, $includedCodesByEmp[$adj->employee_id] ?? [], true)) {
                                $matchingAdjIds[] = $adj->id;
                            }
                        }
                    }

                    foreach (array_chunk($matchingAdjIds, 500) as $adjChunk) {
                        PayrollAdjustment::whereIn('id', $adjChunk)
                            ->update([
                                'status' => 'applied',
                                'target_payroll_run_id' => $run->id,
                            ]);
                    }
                }
            }

            // 3. Decrement employee_pay_components.remaining_balance by actual collected line amounts (batched)
            $itemIds = $run->items->pluck('id')->all();
            if (! empty($itemIds)) {
                $collectedByEpc = [];
                foreach (array_chunk($itemIds, 500) as $itemChunk) {
                    $rows = PayrollItemLine::whereIn('payroll_item_id', $itemChunk)
                        ->whereNotNull('employee_pay_component_id')
                        ->where('line_type', 'DEDUCTION')
                        ->selectRaw('employee_pay_component_id, SUM(amount) as collected_total')
                        ->groupBy('employee_pay_component_id')
                        ->get();

                    foreach ($rows as $row) {
                        $epcId = (int) $row->employee_pay_component_id;
                        $collectedByEpc[$epcId] = $this->round2(($collectedByEpc[$epcId] ?? 0.0) + (float) $row->collected_total);
                    }
                }

                if (! empty($collectedByEpc)) {
                    $this->adjustEmployeePayComponentBalances($collectedByEpc, -1);
                }
            }

            // 4. Bulk-lock all payroll_items for this run
            PayrollItem::where('payroll_run_id', $run->id)->update(['status' => 'LOCKED']);

            // 5. Bulk-create immutable Payslip rows with pre-aggregated YTD summary (no per-row queries or PDF rendering)
            $existingPayslipItemIds = array_flip(
                Payslip::where('payroll_run_id', $run->id)->pluck('payroll_item_id')->all()
            );
            $existingNumbers = array_flip(
                Payslip::where('payslip_number', 'like', "PS-{$ym}-%")->pluck('payslip_number')->all()
            );
            $seq = count($existingNumbers) + 1;
            $now = now();
            $payDateStr = $run->pay_date ? Carbon::parse($run->pay_date)->toDateString() : null;
            $companySnapshot = [
                'name' => $run->organization?->name ?? 'Intelligent AI Camera Hub',
                'address' => $run->organization?->address,
                'logo' => $run->organization?->logo,
            ];
            $runSnapshot = [
                'id' => $run->id,
                'run_code' => $run->run_code,
                'cycle_type' => $run->cycle_type,
                'period_start' => $startStr,
                'period_end' => $endStr,
                'pay_date' => $payDateStr,
            ];

            $payslipsToInsert = [];
            foreach ($run->items as $item) {
                if (isset($existingPayslipItemIds[$item->id])) {
                    $seq++;

                    continue;
                }

                $emp = $item->employee;
                $profile = $item->compensationProfile;
                $prior = $priorYtdByEmp[$emp->id] ?? ['gross' => 0.0, 'tax' => 0.0, 'net' => 0.0];
                $ytdStats = [
                    'ytd_gross' => $this->round2($prior['gross'] + (float) $item->gross_pay),
                    'ytd_tax' => $this->round2($prior['tax'] + (float) $item->tax_deduction),
                    'ytd_net' => $this->round2($prior['net'] + (float) $item->net_pay),
                ];

                $empCode = preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($emp->employee_code ?: $emp->id));
                $empCodeShort = substr($empCode, 0, 24);
                $payslipNumber = sprintf('PS-%s-%04d-%s', $ym, $seq, $empCodeShort);
                if (isset($existingNumbers[$payslipNumber])) {
                    $payslipNumber = sprintf('PS-%s-R%d-%04d-%s', $ym, $run->id, $seq, $empCodeShort);
                }
                while (isset($existingNumbers[$payslipNumber])) {
                    $seq++;
                    $payslipNumber = sprintf('PS-%s-R%d-%04d-%s', $ym, $run->id, $seq, $empCodeShort);
                }
                $existingNumbers[$payslipNumber] = true;

                $earnings = [];
                $deductions = [];
                foreach ($item->lines as $l) {
                    if ($l->line_type === 'EARNING') {
                        $earnings[] = [
                            'code' => $l->code,
                            'description' => $l->description,
                            'quantity' => (float) $l->quantity,
                            'rate' => (float) $l->rate,
                            'multiplier' => (float) $l->multiplier,
                            'amount' => (float) $l->amount,
                            'is_taxable' => (bool) $l->is_taxable,
                        ];
                    } elseif ($l->line_type === 'DEDUCTION') {
                        $deductions[] = [
                            'code' => $l->code,
                            'description' => $l->description,
                            'quantity' => (float) $l->quantity,
                            'rate' => (float) $l->rate,
                            'multiplier' => (float) $l->multiplier,
                            'amount' => (float) $l->amount,
                        ];
                    }
                }

                $snapshotPayload = [
                    'company' => $companySnapshot,
                    'run' => $runSnapshot,
                    'employee' => [
                        'id' => $emp->id,
                        'employee_code' => $emp->employee_code,
                        'full_name' => trim("{$emp->first_name} {$emp->last_name}"),
                        'department' => $emp->department?->name ?? 'General',
                        'designation' => $emp->designation?->name ?? 'Staff',
                        'pay_basis' => $item->pay_basis,
                        'currency' => $profile?->currency ?? 'PHP',
                        'tax_status' => $profile?->tax_status ?? 'standard',
                        'payment_method' => $profile?->payment_method ?? 'bank_transfer',
                        'bank_name' => $profile?->bank_name,
                        'bank_account_last4' => $profile?->bank_account_last4,
                    ],
                    'attendance' => [
                        'scheduled_days' => (float) $item->scheduled_days,
                        'present_days' => (float) $item->present_days,
                        'half_days' => (float) $item->half_days,
                        'paid_leave_days' => (float) $item->paid_leave_days,
                        'unpaid_leave_days' => (float) $item->unpaid_leave_days,
                        'absent_days' => (float) $item->absent_days,
                        'rest_days' => (float) $item->rest_days,
                        'holiday_days' => (float) $item->holiday_days,
                        'payable_days' => (float) $item->payable_days,
                        'late_minutes' => (int) $item->late_minutes,
                        'undertime_minutes' => (int) $item->undertime_minutes,
                        'overtime_minutes' => (int) $item->overtime_minutes,
                        'night_diff_minutes' => (int) $item->night_diff_minutes,
                    ],
                    'earnings' => $earnings,
                    'deductions' => $deductions,
                    'totals' => [
                        'basic_pay' => (float) $item->basic_pay,
                        'overtime_pay' => (float) $item->overtime_pay,
                        'holiday_rest_pay' => (float) $item->holiday_rest_pay,
                        'night_diff_pay' => (float) $item->night_diff_pay,
                        'allowances_total' => (float) $item->allowances_total,
                        'gross_pay' => (float) $item->gross_pay,
                        'total_deductions' => (float) $item->total_deductions,
                        'net_pay' => (float) $item->net_pay,
                        'arrears_carried_over' => (float) $item->arrears_carried_over,
                    ],
                    'ytd_summary' => $ytdStats,
                ];

                $payslipsToInsert[] = [
                    'payroll_run_id' => $run->id,
                    'payroll_item_id' => $item->id,
                    'employee_id' => $emp->id,
                    'payslip_number' => $payslipNumber,
                    'period_start' => $startStr,
                    'period_end' => $endStr,
                    'pay_date' => $payDateStr,
                    'snapshot_payload' => json_encode($snapshotPayload),
                    'pdf_storage_path' => null,
                    'published_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $seq++;
            }

            foreach (array_chunk($payslipsToInsert, 250) as $payslipChunk) {
                Payslip::insert($payslipChunk);
            }

            $issuedPayslips = Payslip::where('payroll_run_id', $run->id)
                ->get(['id', 'employee_id', 'payslip_number', 'pdf_storage_path']);

            $run->update([
                'status' => PayrollRun::STATUS_FINALIZED,
                'finalized_by' => $actor->id,
                'finalized_at' => $now,
            ]);
        });

        // 6. Outside DB transaction: fan out asynchronous PDF generation jobs
        foreach ($issuedPayslips as $payslip) {
            if (! $payslip->pdf_storage_path) {
                GeneratePayslipPdfJob::dispatch($payslip->id);
            }
        }

        // 7. Outside DB transaction: bulk-insert payslip notifications and dispatch async broadcasts
        $this->notifyIssuedPayslipsBulk($issuedPayslips, $employeesById, $run->id, $startStr, $endStr);

        return $run->fresh(['policy', 'group']);
    }

    /**
     * Batch-adjust remaining_balance on employee_pay_components with row-level locks.
     *
     * @param  array<int, float>  $amountsByEpcId
     */
    private function adjustEmployeePayComponentBalances(array $amountsByEpcId, int $direction): void
    {
        $epcIds = array_keys($amountsByEpcId);
        foreach (array_chunk($epcIds, 500) as $idChunk) {
            $components = EmployeePayComponent::whereIn('id', $idChunk)
                ->lockForUpdate()
                ->get(['id', 'remaining_balance']);

            $updates = [];
            foreach ($components as $epc) {
                if ($epc->remaining_balance === null) {
                    continue;
                }
                $delta = $amountsByEpcId[$epc->id] ?? 0.0;
                $newBalance = $direction < 0
                    ? max(0.00, $this->round2((float) $epc->remaining_balance - $delta))
                    : $this->round2((float) $epc->remaining_balance + $delta);
                $updates[$epc->id] = $newBalance;
            }

            if (empty($updates)) {
                continue;
            }

            $cases = [];
            $bindings = [];
            foreach ($updates as $id => $balance) {
                $cases[] = 'WHEN ? THEN CAST(? AS DECIMAL(12, 2))';
                $bindings[] = $id;
                $bindings[] = $balance;
            }
            $now = now();
            $bindings[] = $now;
            $updateIds = array_keys($updates);
            $placeholders = implode(',', array_fill(0, count($updateIds), '?'));
            foreach ($updateIds as $id) {
                $bindings[] = $id;
            }

            DB::update(
                'UPDATE employee_pay_components SET remaining_balance = CASE id ' . implode(' ', $cases) . ' END, updated_at = ? WHERE id IN (' . $placeholders . ')',
                $bindings
            );
        }
    }

    /**
     * Bulk-insert payslip notification records and dispatch async broadcasts outside the payroll transaction.
     *
     * @param  Collection<int, Payslip>  $issuedPayslips
     * @param  Collection<int, Employee>  $employeesById
     */
    private function notifyIssuedPayslipsBulk(
        Collection $issuedPayslips,
        Collection $employeesById,
        int $runId,
        string $startStr,
        string $endStr
    ): void {
        if ($issuedPayslips->isEmpty()) {
            return;
        }

        $now = now();
        $nowIso = $now->toISOString();
        $rows = [];
        $broadcastPayloads = [];

        foreach ($issuedPayslips as $payslip) {
            $emp = $employeesById->get($payslip->employee_id);
            $userId = $emp?->user_id;
            if (! $userId) {
                continue;
            }

            $id = (string) Str::uuid();
            $title = 'Payslip Issued';
            $message = "Your payslip {$payslip->payslip_number} ({$startStr} to {$endStr}) is now available.";
            $meta = ['payslip_id' => $payslip->id, 'payroll_run_id' => $runId];
            $payload = [
                'title' => $title,
                'message' => $message,
                'level' => 'info',
                'category' => 'payroll',
                'action_url' => '#selfservice',
                'meta' => $meta,
            ];

            $rows[] = [
                'id' => $id,
                'type' => 'App\\Notifications\\SystemNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => (int) $userId,
                'data' => json_encode($payload),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $broadcastPayloads[] = [
                'id' => $id,
                'user_id' => (int) $userId,
                'notifiable_id' => (int) $userId,
                'type' => 'App\\Notifications\\SystemNotification',
                'title' => $title,
                'message' => $message,
                'level' => 'info',
                'category' => 'payroll',
                'action_url' => '#selfservice',
                'meta' => $meta,
                'data' => $payload,
                'read_at' => null,
                'created_at' => $nowIso,
            ];
        }

        if (empty($rows)) {
            return;
        }

        try {
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('notifications')->insert($chunk);
            }
        } catch (\Throwable $e) {
            Log::warning("PayrollComputationService: Failed to bulk-insert payslip notifications for run #{$runId}: {$e->getMessage()}");

            return;
        }

        foreach ($broadcastPayloads as $normalized) {
            try {
                event(new NotificationCreated($normalized));
            } catch (\Throwable $e) {
                Log::debug("PayrollComputationService: Broadcast skipped for user {$normalized['user_id']}: {$e->getMessage()}");
            }
        }
    }

    /**
     * Void a payroll run, unlocking attendance records, reverting applied adjustments, and restoring loan balances.
     */
    public function voidRun(PayrollRun $run, User $actor, string $voidReason): PayrollRun
    {
        if ($run->status === PayrollRun::STATUS_VOIDED) {
            throw ValidationException::withMessages([
                'status' => ['Payroll run is already VOIDED.'],
            ]);
        }

        if ($run->status === PayrollRun::STATUS_CALCULATING) {
            throw ValidationException::withMessages([
                'status' => ['Cannot void a payroll run while computation is in progress (CALCULATING).'],
            ]);
        }

        DB::transaction(function () use ($run, $actor, $voidReason) {
            $wasFinalized = in_array($run->status, [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID], true);

            if ($wasFinalized) {
                AttendanceRecord::where('locked_by_payroll_run_id', $run->id)
                    ->update(['locked_by_payroll_run_id' => null]);

                PayrollAdjustment::where('target_payroll_run_id', $run->id)
                    ->where('status', 'applied')
                    ->update([
                        'status' => 'pending',
                        'target_payroll_run_id' => null,
                    ]);

                $itemIds = PayrollItem::where('payroll_run_id', $run->id)->pluck('id')->all();
                if (! empty($itemIds)) {
                    $collectedByEpc = [];
                    foreach (array_chunk($itemIds, 500) as $itemChunk) {
                        $rows = PayrollItemLine::whereIn('payroll_item_id', $itemChunk)
                            ->whereNotNull('employee_pay_component_id')
                            ->where('line_type', 'DEDUCTION')
                            ->selectRaw('employee_pay_component_id, SUM(amount) as collected_total')
                            ->groupBy('employee_pay_component_id')
                            ->get();

                        foreach ($rows as $row) {
                            $epcId = (int) $row->employee_pay_component_id;
                            $collectedByEpc[$epcId] = $this->round2(($collectedByEpc[$epcId] ?? 0.0) + (float) $row->collected_total);
                        }
                    }

                    if (! empty($collectedByEpc)) {
                        $this->adjustEmployeePayComponentBalances($collectedByEpc, 1);
                    }
                }
            }

            $run->update([
                'status' => PayrollRun::STATUS_VOIDED,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $voidReason,
            ]);
        });

        return $run->fresh(['policy', 'group']);
    }

    /**
     * @return array{item: PayrollItem, blocking_anomalies: int}
     */
    private function computeEmployeeItem(
        PayrollRun $run,
        PayrollPolicy $policy,
        array $policySnapshot,
        Employee $employee,
        EmployeeCompensationProfile $profile,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        int $totalPeriodDays,
        Collection $empRecords,
        Collection $empApprovedOt,
        Collection $empLeaves,
        Collection $empAssignments,
        Collection $empComponents,
        Collection $empAdjustments,
        Collection $statutoryRows,
        Collection $taxBrackets
    ): array {
        $recordsByDate = $empRecords->keyBy(fn ($r) => $r->date instanceof Carbon ? $r->date->toDateString() : substr((string) $r->date, 0, 10));
        $approvedOtByDate = [];
        foreach ($empApprovedOt as $ot) {
            $d = $ot->work_date instanceof Carbon ? $ot->work_date->toDateString() : substr((string) $ot->work_date, 0, 10);
            $approvedOtByDate[$d] = ($approvedOtByDate[$d] ?? 0) + (int) ($ot->approved_minutes ?? $ot->requested_minutes);
        }

        $stdHours = max(0.01, (float) ($policy->standard_hours_per_day ?? 8.00));
        $stdDayMin = (int) round($stdHours * 60);
        $workingDaysPerYear = max(1, (int) ($policy->working_days_per_year ?? 261));
        $rateDivisorMode = (string) ($policy->rate_divisor_mode ?? 'working_days_per_year');
        $incompletePolicy = (string) ($policy->incomplete_punch_policy ?? 'block_run');
        $otApprovalMode = (string) ($policy->overtime_approval_mode ?? 'pre_approved_only');
        $restDayPaidUnworked = (bool) ($policy->rest_day_is_paid_if_unworked ?? false);
        $specialNonWorkingPaidUnworked = (bool) ($policy->special_non_working_paid_unworked ?? false);
        $multipliers = $policySnapshot['ot_multipliers'];

        // Counters
        $activeCalendarDays = 0;
        $scheduledDays = 0.0;
        $presentDays = 0.0;
        $presentRegularDays = 0.0;
        $halfDays = 0.0;
        $halfDayUnpaidCount = 0;
        $paidLeaveDays = 0.0;
        $unpaidLeaveDays = 0.0;
        $absentDays = 0.0;
        $restDays = 0.0;
        $holidayDays = 0.0;
        $paidUnworkedHolidayDays = 0.0;
        $workedRegularHolidayDays = 0.0;

        $regularWorkedMinutes = 0;
        $lateMinutes = 0;
        $undertimeMinutes = 0;
        $deductibleUndertimeMinutes = 0;
        $overtimeMinutes = 0;
        $nightDiffMinutes = 0;
        $paidLeaveHours = 0.0;
        $paidUnworkedHolidayHours = 0.0;

        $anomalyFlags = [];
        $blockingAnomalies = 0;
        $workedDaysDetail = [];

        $joinStr = $employee->date_of_joining?->toDateString();
        $leaveStr = $employee->date_of_leaving?->toDateString();

        foreach (CarbonPeriod::create($periodStart, $periodEnd) as $dayCarbon) {
            $d = $dayCarbon->format('Y-m-d');

            if (($joinStr && $d < $joinStr) || ($leaveStr && $d > $leaveStr)) {
                continue;
            }
            $activeCalendarDays++;

            /** @var AttendanceRecord|null $rec */
            $rec = $recordsByDate->get($d);
            $isRestDay = $employee->isRestDay($dayCarbon, $empAssignments);
            $holiday = $this->attendanceService->findHoliday($dayCarbon, $employee);
            $workDayType = $rec?->work_day_type ?: $this->classifyWorkDayType($isRestDay, $holiday);

            $matchingLeave = $empLeaves->first(function ($lr) use ($d) {
                $s = $lr->start_date instanceof Carbon ? $lr->start_date->toDateString() : substr((string) $lr->start_date, 0, 10);
                $e = $lr->end_date instanceof Carbon ? $lr->end_date->toDateString() : substr((string) $lr->end_date, 0, 10);

                return $d >= $s && $d <= $e;
            });
            $leaveIsPaid = $matchingLeave ? (bool) ($matchingLeave->leaveType?->is_paid ?? true) : false;
            $leavePortion = $matchingLeave?->day_portion ?? 'full_day';

            if (! $rec) {
                $isPaidHol = $this->isPaidUnworkedHoliday($workDayType, $holiday, $specialNonWorkingPaidUnworked);
                if ($isPaidHol) {
                    $holidayDays += 1.0;
                    $paidUnworkedHolidayDays += 1.0;
                    $paidUnworkedHolidayHours += $stdHours;
                    if (! $isRestDay) {
                        $scheduledDays += 1.0;
                    }
                } elseif ($matchingLeave) {
                    if (! $isRestDay) {
                        $scheduledDays += 1.0;
                    }
                    if ($leavePortion === 'full_day') {
                        if ($leaveIsPaid) {
                            $paidLeaveDays += 1.0;
                            $paidLeaveHours += $stdHours;
                        } else {
                            $unpaidLeaveDays += 1.0;
                        }
                    } else {
                        if ($leaveIsPaid) {
                            $paidLeaveDays += 0.5;
                            $paidLeaveHours += ($stdHours * 0.5);
                        } else {
                            $unpaidLeaveDays += 0.5;
                        }
                        $halfDayUnpaidCount += 1;
                    }
                } elseif ($isRestDay) {
                    $restDays += 1.0;
                } else {
                    $scheduledDays += 1.0;
                    $absentDays += 1.0;
                }

                continue;
            }

            if ($rec->status === 'not_employed') {
                continue;
            }

            if ($rec->status === 'incomplete' || $rec->is_anomaly) {
                $anomalyFlags[] = [
                    'date' => $d,
                    'type' => $rec->anomaly_type ?? 'INCOMPLETE_PUNCH',
                    'attendance_record_id' => $rec->id,
                    'status' => $rec->status,
                ];

                if ($rec->status === 'incomplete') {
                    if ($incompletePolicy === 'block_run') {
                        $blockingAnomalies++;
                        if (! $isRestDay) {
                            $scheduledDays += 1.0;
                        }
                    } elseif ($incompletePolicy === 'treat_as_absent') {
                        if (! $isRestDay) {
                            $scheduledDays += 1.0;
                            $absentDays += 1.0;
                        }
                    } elseif ($incompletePolicy === 'treat_as_half_day') {
                        if (! $isRestDay) {
                            $scheduledDays += 1.0;
                        }
                        $halfDays += 1.0;
                        $regularWorkedMinutes += (int) round($stdDayMin * 0.5);
                    }

                    continue;
                }
            }

            if ($rec->status === 'rest_day') {
                $restDays += 1.0;

                continue;
            }

            if ($rec->status === 'holiday') {
                $holidayDays += 1.0;
                if (! $isRestDay) {
                    $scheduledDays += 1.0;
                }
                if ($this->isPaidUnworkedHoliday($workDayType, $holiday, $specialNonWorkingPaidUnworked)) {
                    $paidUnworkedHolidayDays += 1.0;
                    $paidUnworkedHolidayHours += $stdHours;
                }

                continue;
            }

            if ($rec->status === 'on_leave') {
                if (! $isRestDay) {
                    $scheduledDays += 1.0;
                }
                if ($leaveIsPaid || ! $matchingLeave) {
                    $paidLeaveDays += 1.0;
                    $paidLeaveHours += $stdHours;
                } else {
                    $unpaidLeaveDays += 1.0;
                }

                continue;
            }

            if ($rec->status === 'absent') {
                if (! $isRestDay) {
                    $scheduledDays += 1.0;
                    $absentDays += 1.0;
                } else {
                    $restDays += 1.0;
                }

                continue;
            }

            // Worked day (present, late, early_out, late_and_early_out, half_day)
            $workedMin = (int) ($rec->worked_minutes ?: round((float) $rec->total_work_hours * 60));
            $rawOtMin = (int) ($rec->overtime_minutes ?: round((float) $rec->overtime_hours * 60));
            if ($otApprovalMode === 'auto') {
                $dayApprovedOtMin = $rawOtMin;
            } else {
                $reqSum = (int) ($approvedOtByDate[$d] ?? 0);
                $dayApprovedOtMin = $reqSum > 0
                    ? min($rawOtMin, $reqSum)
                    : (int) ($rec->approved_overtime_minutes ?? 0);
            }
            $dayNdMin = (int) ($rec->night_diff_minutes ?? 0);
            $dayLateMin = (int) ($rec->late_minutes ?? 0);
            $dayUtMin = (int) ($rec->undertime_minutes ?? 0);

            $dayRegularWorkedMin = max(0, $workedMin - $rawOtMin);
            if ($dayRegularWorkedMin === 0 && $workedMin > 0) {
                $dayRegularWorkedMin = min($workedMin, $stdDayMin);
            }

            $regularWorkedMinutes += $dayRegularWorkedMin;
            $lateMinutes += $dayLateMin;
            $undertimeMinutes += $dayUtMin;
            $deductibleUndertimeMinutes += $dayUtMin;
            $overtimeMinutes += $dayApprovedOtMin;
            $nightDiffMinutes += $dayNdMin;

            $hasHalfDayLeave = $matchingLeave && in_array($leavePortion, ['first_half', 'second_half'], true);

            if ($rec->status === 'half_day' || $hasHalfDayLeave) {
                if (! $isRestDay) {
                    $scheduledDays += 1.0;
                }
                if ($workedMin > 0) {
                    $halfDays += 1.0;
                }
                if ($hasHalfDayLeave) {
                    if ($leaveIsPaid) {
                        $paidLeaveDays += 0.5;
                        $paidLeaveHours += ($stdHours * 0.5);
                    } else {
                        $unpaidLeaveDays += 0.5;
                    }
                    if ($workedMin === 0 && ! $isRestDay) {
                        $halfDayUnpaidCount += 1;
                    }
                } else {
                    // Half-day without leave: 0.5 day deduction only; do not double-deduct undertime_minutes
                    $deductibleUndertimeMinutes -= $dayUtMin;
                    if ($workedMin > 0) {
                        $halfDayUnpaidCount += 1;
                    } elseif (! $isRestDay) {
                        $absentDays += 1.0;
                    }
                }
            } else {
                if (in_array($workDayType, ['regular', 'special_working', 'company_holiday'], true)) {
                    $scheduledDays += 1.0;
                    $presentDays += 1.0;
                    $presentRegularDays += 1.0;
                } else {
                    if (! $isRestDay) {
                        $scheduledDays += 1.0;
                    } else {
                        $restDays += 1.0;
                    }
                    if (str_contains($workDayType, 'holiday')) {
                        $holidayDays += 1.0;
                    }
                    $presentDays += 1.0;

                    if ($workDayType === 'regular_holiday' && ! $isRestDay) {
                        // Base 1.0x on regular holiday covered in monthly basic_pay; do not increment paidUnworkedHolidayDays
                        $workedRegularHolidayDays += 1.0;
                    }
                }
            }

            $workedDaysDetail[] = [
                'date' => $d,
                'work_day_type' => $workDayType,
                'is_rest_day' => $isRestDay,
                'regular_minutes' => $dayRegularWorkedMin,
                'ot_minutes' => $dayApprovedOtMin,
                'nd_minutes' => $dayNdMin,
            ];
        }

        // Derived Rates (4-decimal precision)
        $payBasis = (string) $profile->pay_basis;
        $baseRate = (float) $profile->base_rate;

        if ($payBasis === 'monthly') {
            if ($run->cycle_type === 'monthly') {
                $fullPeriodBasic = $this->round2($baseRate);
            } elseif ($run->cycle_type === 'transition') {
                $monthDays = max(1, CarbonImmutable::create($run->period_year, $run->period_month, 1)->daysInMonth);
                $fullPeriodBasic = $this->round2(($totalPeriodDays / $monthDays) * $baseRate);
            } else {
                $fullPeriodBasic = $this->round2($baseRate / 2.0);
            }

            $basicPay = $activeCalendarDays < $totalPeriodDays
                ? $this->round2($fullPeriodBasic * ($activeCalendarDays / max(1, $totalPeriodDays)))
                : $fullPeriodBasic;

            if ($profile->daily_rate_override !== null) {
                $dailyRate = $this->round4((float) $profile->daily_rate_override);
            } elseif ($rateDivisorMode === 'actual_period_days') {
                $dailyRate = $this->round4($basicPay / max(1.0, $scheduledDays));
            } else {
                $dailyRate = $this->round4(($baseRate * 12.0) / $workingDaysPerYear);
            }

            $hourlyRate = $profile->hourly_rate_override !== null
                ? $this->round4((float) $profile->hourly_rate_override)
                : $this->round4($dailyRate / $stdHours);
        } elseif ($payBasis === 'daily') {
            $dailyRate = $profile->daily_rate_override !== null
                ? $this->round4((float) $profile->daily_rate_override)
                : $this->round4($baseRate);
            $hourlyRate = $profile->hourly_rate_override !== null
                ? $this->round4((float) $profile->hourly_rate_override)
                : $this->round4($dailyRate / $stdHours);
            $basicPay = $this->round2(($presentRegularDays + (0.5 * $halfDays) + $paidLeaveDays + $paidUnworkedHolidayDays) * $dailyRate);
        } else {
            // hourly
            $hourlyRate = $profile->hourly_rate_override !== null
                ? $this->round4((float) $profile->hourly_rate_override)
                : $this->round4($baseRate);
            $dailyRate = $profile->daily_rate_override !== null
                ? $this->round4((float) $profile->daily_rate_override)
                : $this->round4($hourlyRate * $stdHours);

            $regularHoursOnly = 0.0;
            foreach ($workedDaysDetail as $wd) {
                if (in_array($wd['work_day_type'], ['regular', 'special_working', 'company_holiday'], true)) {
                    $regularHoursOnly += ($wd['regular_minutes'] / 60.0);
                }
            }
            $basicPay = $this->round2(($regularHoursOnly + $paidLeaveHours + $paidUnworkedHolidayHours) * $hourlyRate);
        }

        $minuteRate = $hourlyRate / 60.0;

        // Absence, Late & Undertime Deductions
        $unpaidAbsenceDays = $absentDays + $unpaidLeaveDays + (0.5 * $halfDayUnpaidCount);
        $absenceDeduction = 0.00;
        $lateDeduction = 0.00;
        $undertimeDeduction = 0.00;

        if ($payBasis === 'monthly') {
            $fallbackThreshold = (float) ($policy->high_absence_fallback_threshold ?? 0.50);
            if ($rateDivisorMode === 'working_days_per_year' && $scheduledDays > 0 && $unpaidAbsenceDays > ($scheduledDays * $fallbackThreshold)) {
                $payableRegularDays = $presentRegularDays + (0.5 * $halfDays) + $paidLeaveDays + $paidUnworkedHolidayDays + $workedRegularHolidayDays;
                $netBasicPay = min($basicPay, $this->round2($payableRegularDays * $dailyRate));
                $absenceDeduction = max(0.00, $this->round2($basicPay - $netBasicPay));
            } else {
                $absenceDeduction = min($basicPay, $this->round2($unpaidAbsenceDays * $dailyRate));
            }
            $lateDeduction = $this->round2($lateMinutes * $minuteRate);
            $undertimeDeduction = $this->round2($deductibleUndertimeMinutes * $minuteRate);
        } elseif ($payBasis === 'daily') {
            $lateDeduction = $this->round2($lateMinutes * $minuteRate);
            $undertimeDeduction = $this->round2($deductibleUndertimeMinutes * $minuteRate);
        }

        // Holiday / Rest-Day Incremental Pay, Overtime Pay, and Night Differential Pay
        $holidayRestPay = 0.00;
        $overtimePay = 0.00;
        $nightDiffPay = 0.00;

        $earningLines = [];
        $deductionLines = [];
        $sortOrder = 10;

        $earningLines[] = [
            'pay_component_id' => null,
            'employee_pay_component_id' => null,
            'line_type' => 'EARNING',
            'code' => 'BASIC_PAY',
            'description' => 'Basic Pay',
            'quantity' => $payBasis === 'monthly' ? ($activeCalendarDays / max(1, $totalPeriodDays)) : ($payBasis === 'daily' ? $presentRegularDays + (0.5 * $halfDays) + $paidLeaveDays + $paidUnworkedHolidayDays : $this->round4($regularWorkedMinutes / 60)),
            'rate' => $payBasis === 'monthly' ? $basicPay : ($payBasis === 'daily' ? $dailyRate : $hourlyRate),
            'multiplier' => 1.0000,
            'amount' => $basicPay,
            'is_taxable' => true,
            'sort_order' => $sortOrder++,
        ];

        $otByType = [];
        $holByType = [];
        $ndByType = [];

        foreach ($workedDaysDetail as $wd) {
            $type = $wd['work_day_type'];
            $mults = $multipliers[$type] ?? ['work' => 1.00, 'ot' => 1.25, 'nd' => (float) ($policy->night_diff_rate ?? 0.10)];
            $workMult = (float) ($mults['work'] ?? 1.00);
            $otMult = (float) ($mults['ot'] ?? 1.25);
            $ndMult = (float) ($mults['nd'] ?? (float) ($policy->night_diff_rate ?? 0.10));

            $regHrs = $wd['regular_minutes'] / 60.0;
            $otHrs = $wd['ot_minutes'] / 60.0;
            $ndHrs = $wd['nd_minutes'] / 60.0;

            // Incremental work premium
            $incrementalWorkMult = 0.0;
            if ($payBasis === 'monthly') {
                if ($type === 'regular_holiday') {
                    $incrementalWorkMult = max(0.0, $workMult - 1.00);
                } elseif ($type === 'special_non_working') {
                    $incrementalWorkMult = $specialNonWorkingPaidUnworked ? max(0.0, $workMult - 1.00) : $workMult;
                } elseif (in_array($type, ['rest_day', 'rest_day_special_non_working', 'rest_day_regular_holiday'], true)) {
                    $incrementalWorkMult = $restDayPaidUnworked ? max(0.0, $workMult - 1.00) : $workMult;
                }
            } else {
                // daily / hourly: non-regular days pay full work multiplier in holiday_rest_pay
                if (! in_array($type, ['regular', 'special_working', 'company_holiday'], true)) {
                    $incrementalWorkMult = $workMult;
                }
            }

            if ($incrementalWorkMult > 0 && $regHrs > 0) {
                $amt = $this->round2($regHrs * $hourlyRate * $incrementalWorkMult);
                $holidayRestPay = $this->round2($holidayRestPay + $amt);
                $holByType[$type] = [
                    'hours' => ($holByType[$type]['hours'] ?? 0.0) + $regHrs,
                    'mult' => $incrementalWorkMult,
                    'amount' => $this->round2(($holByType[$type]['amount'] ?? 0.0) + $amt),
                ];
            }

            if ($otHrs > 0) {
                $amt = $this->round2($otHrs * $hourlyRate * $otMult);
                $overtimePay = $this->round2($overtimePay + $amt);
                $otByType[$type] = [
                    'hours' => ($otByType[$type]['hours'] ?? 0.0) + $otHrs,
                    'mult' => $otMult,
                    'amount' => $this->round2(($otByType[$type]['amount'] ?? 0.0) + $amt),
                ];
            }

            if ($ndHrs > 0) {
                $amt = $this->round2($ndHrs * $hourlyRate * $workMult * $ndMult);
                $nightDiffPay = $this->round2($nightDiffPay + $amt);
                $ndByType[$type] = [
                    'hours' => ($ndByType[$type]['hours'] ?? 0.0) + $ndHrs,
                    'mult' => $this->round4($workMult * $ndMult),
                    'amount' => $this->round2(($ndByType[$type]['amount'] ?? 0.0) + $amt),
                ];
            }
        }

        foreach ($holByType as $type => $info) {
            $earningLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'EARNING',
                'code' => 'HOL_' . strtoupper($type),
                'description' => 'Holiday / Rest Day Premium (' . str_replace('_', ' ', $type) . ')',
                'quantity' => $this->round4($info['hours']),
                'rate' => $hourlyRate,
                'multiplier' => $this->round4($info['mult']),
                'amount' => $info['amount'],
                'is_taxable' => true,
                'sort_order' => $sortOrder++,
            ];
        }

        foreach ($otByType as $type => $info) {
            $earningLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'EARNING',
                'code' => 'OT_' . strtoupper($type),
                'description' => 'Overtime Pay (' . str_replace('_', ' ', $type) . ')',
                'quantity' => $this->round4($info['hours']),
                'rate' => $hourlyRate,
                'multiplier' => $this->round4($info['mult']),
                'amount' => $info['amount'],
                'is_taxable' => true,
                'sort_order' => $sortOrder++,
            ];
        }

        foreach ($ndByType as $type => $info) {
            $earningLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'EARNING',
                'code' => 'ND_' . strtoupper($type),
                'description' => 'Night Differential (' . str_replace('_', ' ', $type) . ')',
                'quantity' => $this->round4($info['hours']),
                'rate' => $hourlyRate,
                'multiplier' => $this->round4($info['mult']),
                'amount' => $info['amount'],
                'is_taxable' => true,
                'sort_order' => $sortOrder++,
            ];
        }

        // Pay Components (Earnings & Voluntary/Loan Deductions)
        $monthlyBasicEquivalent = match ($payBasis) {
            'monthly' => $baseRate,
            'daily' => $this->round2(($dailyRate * $workingDaysPerYear) / 12.0),
            default => $this->round2(($hourlyRate * $stdHours * $workingDaysPerYear) / 12.0),
        };

        $allowancesTotal = 0.00;
        $taxableAllowances = 0.00;
        $voluntaryDeductionsQueue = [];
        $monthDays = max(1, CarbonImmutable::create($run->period_year, $run->period_month, 1)->daysInMonth);

        foreach ($empComponents as $epc) {
            $comp = $epc->payComponent;
            if (! $comp || ! $comp->is_active) {
                continue;
            }
            if ($comp->category === 'deduction_loan' && $epc->remaining_balance !== null && $epc->remaining_balance <= 0) {
                continue;
            }

            $rawRate = (float) $epc->amount_or_rate;
            if ($comp->calculation_type === 'per_worked_day') {
                $amount = $this->round2($rawRate * ($presentDays + (0.5 * $halfDays)));
            } elseif ($comp->calculation_type === 'per_worked_hour') {
                $amount = $this->round2($rawRate * ($regularWorkedMinutes / 60.0));
            } else {
                $monthlyAmt = $comp->calculation_type === 'percentage_of_basic'
                    ? $this->round4($monthlyBasicEquivalent * ($rawRate / 100.0))
                    : $rawRate;
                $amount = $this->applyCycleSplit($monthlyAmt, (string) $comp->bimonthly_split_rule, $run->cycle_type, $run->cutoff_sequence, $totalPeriodDays, $monthDays);
            }

            if ($comp->prorate_on_absence && $scheduledDays > 0) {
                $ratio = max(0.0, ($scheduledDays - $unpaidAbsenceDays) / $scheduledDays);
                $amount = $this->round2($amount * $ratio);
            }

            if ($amount <= 0) {
                continue;
            }

            if (str_starts_with($comp->category, 'earning_')) {
                $allowancesTotal = $this->round2($allowancesTotal + $amount);
                if ($comp->is_taxable) {
                    $taxableAllowances = $this->round2($taxableAllowances + $amount);
                }
                $earningLines[] = [
                    'pay_component_id' => $comp->id,
                    'employee_pay_component_id' => $epc->id,
                    'line_type' => 'EARNING',
                    'code' => $comp->code,
                    'description' => $comp->name,
                    'quantity' => 1.0000,
                    'rate' => $amount,
                    'multiplier' => 1.0000,
                    'amount' => $amount,
                    'is_taxable' => (bool) $comp->is_taxable,
                    'sort_order' => $sortOrder++,
                ];
            } else {
                if ($comp->category === 'deduction_loan' && $epc->remaining_balance !== null) {
                    $amount = min($amount, $this->round2((float) $epc->remaining_balance));
                }
                if ($amount > 0) {
                    $voluntaryDeductionsQueue[] = [
                        'pay_component_id' => $comp->id,
                        'employee_pay_component_id' => $epc->id,
                        'code' => $comp->code,
                        'description' => $comp->name,
                        'amount' => $amount,
                        'priority' => (int) $epc->priority,
                    ];
                }
            }
        }

        // Adjustments
        $positiveAdjustments = 0.00;
        $negativeAdjustments = 0.00;
        $taxableAdjustments = 0.00;
        $negativeAdjustmentsQueue = [];
        $includedAdjustmentIds = [];

        foreach ($empAdjustments as $adj) {
            $amt = $this->round2((float) $adj->amount);
            if ($amt <= 0) {
                continue;
            }
            if ($adj->adjustment_type === 'earning') {
                $positiveAdjustments = $this->round2($positiveAdjustments + $amt);
                if ($adj->is_taxable) {
                    $taxableAdjustments = $this->round2($taxableAdjustments + $amt);
                }
                $includedAdjustmentIds[] = (int) $adj->id;
                $earningLines[] = [
                    'pay_component_id' => null,
                    'employee_pay_component_id' => null,
                    'line_type' => 'EARNING',
                    'code' => $adj->code,
                    'description' => $adj->description,
                    'quantity' => 1.0000,
                    'rate' => $amt,
                    'multiplier' => 1.0000,
                    'amount' => $amt,
                    'is_taxable' => (bool) $adj->is_taxable,
                    'sort_order' => $sortOrder++,
                ];
            } else {
                $negativeAdjustments = $this->round2($negativeAdjustments + $amt);
                $negativeAdjustmentsQueue[] = [
                    'pay_component_id' => null,
                    'employee_pay_component_id' => null,
                    'adjustment_id' => (int) $adj->id,
                    'code' => $adj->code,
                    'description' => $adj->description,
                    'amount' => $amt,
                    'priority' => 900,
                ];
            }
        }

        $grossPay = $this->round2($basicPay + $overtimePay + $holidayRestPay + $nightDiffPay + $allowancesTotal + $positiveAdjustments);
        $adjustmentsNet = $this->round2($positiveAdjustments - $negativeAdjustments);

        // Time/attendance deduction lines
        $dedSort = 200;
        if ($absenceDeduction > 0) {
            $deductionLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'DEDUCTION',
                'code' => 'ABSENCE_DEDUCTION',
                'description' => 'Absence / Unpaid Leave Deduction',
                'quantity' => $this->round4($unpaidAbsenceDays),
                'rate' => $dailyRate,
                'multiplier' => 1.0000,
                'amount' => $absenceDeduction,
                'is_taxable' => false,
                'sort_order' => $dedSort++,
            ];
        }
        if ($lateDeduction > 0) {
            $deductionLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'DEDUCTION',
                'code' => 'LATE_DEDUCTION',
                'description' => 'Tardiness Deduction',
                'quantity' => (float) $lateMinutes,
                'rate' => $this->round4($minuteRate),
                'multiplier' => 1.0000,
                'amount' => $lateDeduction,
                'is_taxable' => false,
                'sort_order' => $dedSort++,
            ];
        }
        if ($undertimeDeduction > 0) {
            $deductionLines[] = [
                'pay_component_id' => null,
                'employee_pay_component_id' => null,
                'line_type' => 'DEDUCTION',
                'code' => 'UNDERTIME_DEDUCTION',
                'description' => 'Undertime Deduction',
                'quantity' => (float) $deductibleUndertimeMinutes,
                'rate' => $this->round4($minuteRate),
                'multiplier' => 1.0000,
                'amount' => $undertimeDeduction,
                'is_taxable' => false,
                'sort_order' => $dedSort++,
            ];
        }

        // Statutory Contributions
        $statProfile = $profile->statutory_profile ?? ['sss' => true, 'philhealth' => true, 'pagibig' => true];
        $statutoryBreakdown = $this->computeStatutoryContributions(
            $statutoryRows,
            $statProfile,
            $monthlyBasicEquivalent,
            $grossPay,
            $run->cycle_type,
            $run->cutoff_sequence,
            $totalPeriodDays,
            $monthDays
        );

        $rawStatutoryTotal = 0.00;
        foreach ($statutoryBreakdown as $s) {
            $rawStatutoryTotal = $this->round2($rawStatutoryTotal + $s['amount']);
        }

        // Taxable Income & Withholding Tax
        $netBasicEarnings = max(0.00, $this->round2($basicPay - $absenceDeduction - $lateDeduction - $undertimeDeduction));
        $taxableEarnings = $this->round2($netBasicEarnings + $overtimePay + $holidayRestPay + $nightDiffPay + $taxableAllowances + $taxableAdjustments);
        $taxableIncome = max(0.00, $this->round2($taxableEarnings - $rawStatutoryTotal));

        $rawTax = 0.00;
        if ($profile->tax_status === 'exempt') {
            $rawTax = 0.00;
        } elseif ($profile->tax_status === 'fixed_rate') {
            $rawTax = $this->round2($taxableIncome * (float) ($profile->fixed_tax_rate ?? 0.0));
        } else {
            $rawTax = $this->computeProgressiveTax($taxBrackets, $taxableIncome);
        }

        // Mandatory Deduction Floor Guard & Deferral
        $floor = (float) ($policy->min_net_pay_floor ?? 0.00);
        $netEarningsBeforeStatutory = $this->round2($grossPay - ($lateDeduction + $undertimeDeduction + $absenceDeduction));
        $arrearsCarriedOver = 0.00;

        $collectedStatutory = 0.00;
        $collectedTax = 0.00;

        if ($netEarningsBeforeStatutory <= $floor) {
            $arrearsCarriedOver = $this->round2($arrearsCarriedOver + $rawStatutoryTotal + $rawTax);
        } elseif (($netEarningsBeforeStatutory - $floor) < ($rawStatutoryTotal + $rawTax)) {
            $collectible = max(0.00, $this->round2($netEarningsBeforeStatutory - $floor));
            $remaining = $collectible;

            foreach ($statutoryBreakdown as $s) {
                $take = min($remaining, $s['amount']);
                $take = $this->round2($take);
                if ($take > 0) {
                    $collectedStatutory = $this->round2($collectedStatutory + $take);
                    $remaining = $this->round2($remaining - $take);
                    $deductionLines[] = [
                        'pay_component_id' => null,
                        'employee_pay_component_id' => null,
                        'line_type' => 'DEDUCTION',
                        'code' => $s['scheme_code'],
                        'description' => $s['label'],
                        'quantity' => 1.0000,
                        'rate' => $take,
                        'multiplier' => 1.0000,
                        'amount' => $take,
                        'is_taxable' => false,
                        'sort_order' => $dedSort++,
                    ];
                }
                if ($s['amount'] > $take) {
                    $arrearsCarriedOver = $this->round2($arrearsCarriedOver + ($s['amount'] - $take));
                }
            }

            $taxTake = min($remaining, $rawTax);
            $taxTake = $this->round2($taxTake);
            $collectedTax = $taxTake;
            if ($taxTake > 0) {
                $deductionLines[] = [
                    'pay_component_id' => null,
                    'employee_pay_component_id' => null,
                    'line_type' => 'DEDUCTION',
                    'code' => 'WITHHOLDING_TAX',
                    'description' => 'Withholding Tax (' . $policy->tax_regime . ')',
                    'quantity' => 1.0000,
                    'rate' => $taxTake,
                    'multiplier' => 1.0000,
                    'amount' => $taxTake,
                    'is_taxable' => false,
                    'sort_order' => $dedSort++,
                ];
            }
            if ($rawTax > $taxTake) {
                $arrearsCarriedOver = $this->round2($arrearsCarriedOver + ($rawTax - $taxTake));
            }
        } else {
            foreach ($statutoryBreakdown as $s) {
                if ($s['amount'] > 0) {
                    $collectedStatutory = $this->round2($collectedStatutory + $s['amount']);
                    $deductionLines[] = [
                        'pay_component_id' => null,
                        'employee_pay_component_id' => null,
                        'line_type' => 'DEDUCTION',
                        'code' => $s['scheme_code'],
                        'description' => $s['label'],
                        'quantity' => 1.0000,
                        'rate' => $s['amount'],
                        'multiplier' => 1.0000,
                        'amount' => $s['amount'],
                        'is_taxable' => false,
                        'sort_order' => $dedSort++,
                    ];
                }
            }
            $collectedTax = $rawTax;
            if ($collectedTax > 0) {
                $deductionLines[] = [
                    'pay_component_id' => null,
                    'employee_pay_component_id' => null,
                    'line_type' => 'DEDUCTION',
                    'code' => 'WITHHOLDING_TAX',
                    'description' => 'Withholding Tax (' . $policy->tax_regime . ')',
                    'quantity' => 1.0000,
                    'rate' => $collectedTax,
                    'multiplier' => 1.0000,
                    'amount' => $collectedTax,
                    'is_taxable' => false,
                    'sort_order' => $dedSort++,
                ];
            }
        }

        // Voluntary / Loan / Negative Adjustments against remaining headroom
        $remainingHeadroom = max(0.00, $this->round2($netEarningsBeforeStatutory - $collectedStatutory - $collectedTax - $floor));
        $allOtherQueue = array_merge($voluntaryDeductionsQueue, $negativeAdjustmentsQueue);
        usort($allOtherQueue, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        $collectedOtherDeductions = 0.00;
        foreach ($allOtherQueue as $ded) {
            $take = min($remainingHeadroom, $ded['amount']);
            $take = $this->round2($take);
            if ($take > 0) {
                $collectedOtherDeductions = $this->round2($collectedOtherDeductions + $take);
                $remainingHeadroom = $this->round2($remainingHeadroom - $take);
                if (! empty($ded['adjustment_id'])) {
                    $includedAdjustmentIds[] = (int) $ded['adjustment_id'];
                }
                $deductionLines[] = [
                    'pay_component_id' => $ded['pay_component_id'],
                    'employee_pay_component_id' => $ded['employee_pay_component_id'],
                    'line_type' => 'DEDUCTION',
                    'code' => $ded['code'],
                    'description' => $ded['description'],
                    'quantity' => 1.0000,
                    'rate' => $take,
                    'multiplier' => 1.0000,
                    'amount' => $take,
                    'is_taxable' => false,
                    'sort_order' => $dedSort++,
                ];
            }
            if ($ded['amount'] > $take) {
                $arrearsCarriedOver = $this->round2($arrearsCarriedOver + ($ded['amount'] - $take));
            }
        }

        $totalDeductions = $this->round2(
            $lateDeduction + $undertimeDeduction + $absenceDeduction + $collectedStatutory + $collectedTax + $collectedOtherDeductions
        );
        $netPay = $this->round2($grossPay - $totalDeductions);
        $payableDays = $this->round2($presentDays + (0.5 * $halfDays) + $paidLeaveDays + $paidUnworkedHolidayDays);

        $item = PayrollItem::updateOrCreate(
            [
                'payroll_run_id' => $run->id,
                'employee_id' => $employee->id,
            ],
            [
                'compensation_profile_id' => $profile->id,
                'pay_basis' => $payBasis,
                'base_rate' => $this->round2($baseRate),
                'daily_rate' => $dailyRate,
                'hourly_rate' => $hourlyRate,
                'scheduled_days' => $this->round2($scheduledDays),
                'present_days' => $this->round2($presentDays),
                'half_days' => $this->round2($halfDays),
                'paid_leave_days' => $this->round2($paidLeaveDays),
                'unpaid_leave_days' => $this->round2($unpaidLeaveDays),
                'absent_days' => $this->round2($absentDays),
                'rest_days' => $this->round2($restDays),
                'holiday_days' => $this->round2($holidayDays),
                'payable_days' => $payableDays,
                'regular_worked_minutes' => $regularWorkedMinutes,
                'late_minutes' => $lateMinutes,
                'undertime_minutes' => $undertimeMinutes,
                'overtime_minutes' => $overtimeMinutes,
                'night_diff_minutes' => $nightDiffMinutes,
                'basic_pay' => $basicPay,
                'overtime_pay' => $overtimePay,
                'holiday_rest_pay' => $holidayRestPay,
                'night_diff_pay' => $nightDiffPay,
                'allowances_total' => $allowancesTotal,
                'adjustments_net' => $adjustmentsNet,
                'gross_pay' => $grossPay,
                'late_deduction' => $lateDeduction,
                'undertime_deduction' => $undertimeDeduction,
                'absence_deduction' => $absenceDeduction,
                'statutory_deductions' => $collectedStatutory,
                'tax_deduction' => $collectedTax,
                'other_deductions' => $collectedOtherDeductions,
                'total_deductions' => $totalDeductions,
                'net_pay' => $netPay,
                'arrears_carried_over' => $arrearsCarriedOver,
                'attendance_snapshot' => [
                    'period_start' => $periodStart->toDateString(),
                    'period_end' => $periodEnd->toDateString(),
                    'active_calendar_days' => $activeCalendarDays,
                    'total_period_days' => $totalPeriodDays,
                    'present_regular_days' => $presentRegularDays,
                    'paid_unworked_holiday_days' => $paidUnworkedHolidayDays,
                    'unpaid_absence_days' => $unpaidAbsenceDays,
                    'taxable_income' => $taxableIncome,
                    'included_adjustment_ids' => array_values(array_unique($includedAdjustmentIds)),
                ],
                'anomaly_flags' => $anomalyFlags,
                'status' => 'COMPUTED',
            ]
        );

        PayrollItemLine::where('payroll_item_id', $item->id)->delete();
        $now = now();
        $linesPayload = array_map(fn ($line) => array_merge($line, [
            'payroll_item_id' => $item->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]), array_merge($earningLines, $deductionLines));

        if (! empty($linesPayload)) {
            PayrollItemLine::insert($linesPayload);
        }

        return [
            'item' => $item,
            'blocking_anomalies' => $blockingAnomalies,
        ];
    }

    private function applyCycleSplit(
        float $monthlyAmount,
        string $splitRule,
        string $cycleType,
        int $cutoffSequence,
        int $totalPeriodDays,
        int $daysInMonth
    ): float {
        if ($cycleType === 'monthly') {
            return $this->round2($monthlyAmount);
        }

        if ($cycleType === 'transition') {
            return $this->round2($monthlyAmount * ($totalPeriodDays / max(1, $daysInMonth)));
        }

        $half = $this->round2($monthlyAmount / 2.0);
        return match ($splitRule) {
            'cutoff_1_only' => $cutoffSequence === 1 ? $this->round2($monthlyAmount) : 0.00,
            'cutoff_2_only' => $cutoffSequence === 2 ? $this->round2($monthlyAmount) : 0.00,
            'full_each_cutoff' => $this->round2($monthlyAmount),
            default => $cutoffSequence === 2 ? $this->round2($monthlyAmount - $half) : $half,
        };
    }

    /**
     * @param  array<string, mixed>  $statProfile
     * @return array<int, array{scheme_code: string, label: string, amount: float}>
     */
    private function computeStatutoryContributions(
        Collection $statutoryRows,
        array $statProfile,
        float $monthlyBasicSalary,
        float $grossPay,
        string $cycleType,
        int $cutoffSequence,
        int $totalPeriodDays,
        int $daysInMonth
    ): array {
        $byScheme = $statutoryRows->groupBy(fn ($r) => strtoupper((string) $r->scheme_code));
        $orderedSchemes = ['SSS', 'PHILHEALTH', 'PAGIBIG'];
        foreach ($byScheme->keys() as $scheme) {
            if (! in_array($scheme, $orderedSchemes, true)) {
                $orderedSchemes[] = $scheme;
            }
        }

        $results = [];
        foreach ($orderedSchemes as $scheme) {
            $rows = $byScheme->get($scheme);
            if (! $rows || $rows->isEmpty()) {
                continue;
            }

            $key = strtolower($scheme);
            $enabled = array_key_exists($key, $statProfile) ? (bool) $statProfile[$key] : true;
            if (! $enabled) {
                continue;
            }

            $matchedRow = null;
            foreach ($rows as $row) {
                $basisAmount = $row->basis_type === 'gross_pay' ? $grossPay : $monthlyBasicSalary;
                $min = (float) $row->min_salary;
                $max = $row->max_salary !== null ? (float) $row->max_salary : INF;
                if ($basisAmount >= $min && $basisAmount <= $max) {
                    $matchedRow = $row;
                    break;
                }
            }

            if (! $matchedRow) {
                continue;
            }

            $basisAmount = $matchedRow->basis_type === 'gross_pay' ? $grossPay : $monthlyBasicSalary;
            $effectiveCredit = $matchedRow->salary_credit !== null ? (float) $matchedRow->salary_credit : $basisAmount;
            $monthlyEe = $this->round2((float) $matchedRow->employee_fixed + ($effectiveCredit * (float) $matchedRow->employee_rate));

            if ($matchedRow->floor_amount !== null) {
                $monthlyEe = max((float) $matchedRow->floor_amount, $monthlyEe);
            }
            if ($matchedRow->cap_amount !== null) {
                $monthlyEe = min((float) $matchedRow->cap_amount, $monthlyEe);
            }

            $periodEe = $this->applyCycleSplit(
                $monthlyEe,
                (string) ($matchedRow->bimonthly_split_rule ?? 'split_50_50'),
                $cycleType,
                $cutoffSequence,
                $totalPeriodDays,
                $daysInMonth
            );

            $results[] = [
                'scheme_code' => $scheme,
                'label' => match ($scheme) {
                    'SSS' => 'SSS Contribution (EE)',
                    'PHILHEALTH' => 'PhilHealth Contribution (EE)',
                    'PAGIBIG' => 'Pag-IBIG Contribution (EE)',
                    default => "{$scheme} Contribution (EE)",
                },
                'amount' => $periodEe,
            ];
        }

        return $results;
    }

    private function computeProgressiveTax(Collection $taxBrackets, float $taxableIncome): float
    {
        if ($taxableIncome <= 0 || $taxBrackets->isEmpty()) {
            return 0.00;
        }

        $roundedIncome = $this->round2($taxableIncome);
        $matched = null;
        foreach ($taxBrackets as $bracket) {
            $min = (float) $bracket->min_taxable_income;
            $max = $bracket->max_taxable_income !== null ? (float) $bracket->max_taxable_income : INF;
            if ($roundedIncome >= $min && $roundedIncome <= $max) {
                $matched = $bracket;
                break;
            }
        }

        if (! $matched) {
            $matched = $taxBrackets->last();
        }

        $excess = max(0.0, $roundedIncome - (float) $matched->min_taxable_income);

        return max(0.00, $this->round2((float) $matched->base_tax + ($excess * (float) $matched->excess_rate)));
    }

    private function loadEffectiveStatutoryRows(int $orgId, string $onDate): Collection
    {
        $onDateExclusive = Carbon::parse($onDate)->addDay()->toDateString();

        $all = StatutoryContributionTable::where('is_active', true)
            ->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)->orWhereNull('organization_id');
            })
            ->where('effective_from', '<', $onDateExclusive)
            ->where(function ($q) use ($onDate) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $onDate);
            })
            ->orderByDesc('effective_from')
            ->orderBy('min_salary')
            ->get();

        // Prefer org-specific rows per scheme_code when present
        $byScheme = $all->groupBy(fn ($r) => strtoupper((string) $r->scheme_code));
        $selected = collect();
        foreach ($byScheme as $scheme => $rows) {
            $orgSpecific = $rows->filter(fn ($r) => (int) $r->organization_id === $orgId);
            $chosen = $orgSpecific->isNotEmpty() ? $orgSpecific : $rows->whereNull('organization_id');
            $selected = $selected->merge($chosen);
        }

        return $selected;
    }

    private function loadEffectiveTaxBrackets(int $orgId, string $taxRegime, string $frequency, string $onDate): Collection
    {
        $onDateExclusive = Carbon::parse($onDate)->addDay()->toDateString();

        $all = TaxBracket::where('is_active', true)
            ->where('tax_regime', $taxRegime)
            ->where('period_frequency', $frequency)
            ->where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)->orWhereNull('organization_id');
            })
            ->where('effective_from', '<', $onDateExclusive)
            ->where(function ($q) use ($onDate) {
                $q->whereNull('effective_to')->orWhere('effective_to', '>=', $onDate);
            })
            ->orderBy('bracket_order')
            ->get();

        $orgSpecific = $all->filter(fn ($r) => (int) $r->organization_id === $orgId);

        return ($orgSpecific->isNotEmpty() ? $orgSpecific : $all->whereNull('organization_id'))->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPolicySnapshot(PayrollPolicy $policy): array
    {
        $defaults = PayrollPolicy::DEFAULT_OT_MULTIPLIERS;
        $custom = is_array($policy->ot_multipliers) ? $policy->ot_multipliers : [];
        $mergedMultipliers = [];
        foreach ($defaults as $key => $vals) {
            $mergedMultipliers[$key] = array_merge($vals, $custom[$key] ?? []);
        }

        return [
            'id' => $policy->id,
            'name' => $policy->name,
            'cycle_type' => $policy->cycle_type,
            'cutoff_1_end_day' => $policy->cutoff_1_end_day,
            'cutoff_2_end_day' => $policy->cutoff_2_end_day,
            'working_days_per_year' => (int) $policy->working_days_per_year,
            'rate_divisor_mode' => $policy->rate_divisor_mode,
            'high_absence_fallback_threshold' => (float) $policy->high_absence_fallback_threshold,
            'standard_hours_per_day' => (float) $policy->standard_hours_per_day,
            'night_diff_start' => $policy->night_diff_start,
            'night_diff_end' => $policy->night_diff_end,
            'night_diff_rate' => (float) $policy->night_diff_rate,
            'min_net_pay_floor' => (float) $policy->min_net_pay_floor,
            'tax_regime' => $policy->tax_regime,
            'incomplete_punch_policy' => $policy->incomplete_punch_policy,
            'overtime_approval_mode' => $policy->overtime_approval_mode,
            'rest_day_is_paid_if_unworked' => (bool) $policy->rest_day_is_paid_if_unworked,
            'special_non_working_paid_unworked' => (bool) $policy->special_non_working_paid_unworked,
            'ot_multipliers' => $mergedMultipliers,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $holiday
     */
    private function classifyWorkDayType(bool $isRestDay, ?array $holiday): string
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

    /**
     * @param  array<string, mixed>|null  $holiday
     */
    private function isPaidUnworkedHoliday(string $workDayType, ?array $holiday, bool $specialNonWorkingPaidUnworked): bool
    {
        if (! $holiday) {
            return false;
        }

        if ($workDayType === 'special_non_working' || $workDayType === 'rest_day_special_non_working') {
            return $specialNonWorkingPaidUnworked;
        }

        return (bool) ($holiday['is_paid_if_unworked'] ?? true);
    }

    /**
     * Pre-aggregate prior finalized/paid YTD totals for all employees in a single GROUP BY query.
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, array{gross: float, tax: float, net: float}>
     */
    private function preloadYtdSummaries(array $employeeIds, int $year, string $upToDate, int $excludeRunId): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $yearStart = sprintf('%04d-01-01', $year);
        $upToDateExclusive = Carbon::parse($upToDate)->addDay()->toDateString();
        $result = [];

        foreach (array_chunk($employeeIds, 500) as $empChunk) {
            $rows = PayrollItem::query()
                ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_items.payroll_run_id')
                ->whereIn('payroll_items.employee_id', $empChunk)
                ->whereIn('payroll_runs.status', [PayrollRun::STATUS_FINALIZED, PayrollRun::STATUS_PAID])
                ->where('payroll_runs.period_end', '>=', $yearStart)
                ->where('payroll_runs.period_end', '<', $upToDateExclusive)
                ->where('payroll_items.payroll_run_id', '!=', $excludeRunId)
                ->groupBy('payroll_items.employee_id')
                ->selectRaw('payroll_items.employee_id, COALESCE(SUM(payroll_items.gross_pay), 0) as g, COALESCE(SUM(payroll_items.tax_deduction), 0) as t, COALESCE(SUM(payroll_items.net_pay), 0) as n')
                ->get();

            foreach ($rows as $row) {
                $result[(int) $row->employee_id] = [
                    'gross' => (float) ($row->g ?? 0),
                    'tax' => (float) ($row->t ?? 0),
                    'net' => (float) ($row->n ?? 0),
                ];
            }
        }

        return $result;
    }
}
