<?php

namespace App\Http\Controllers;

use App\Jobs\ComputePayrollRunJob;
use App\Models\PayrollGroup;
use App\Models\PayrollItem;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Services\AuditService;
use App\Services\PayrollComputationService;
use App\Services\PayrollCycleService;
use App\Support\CsvSanitizer;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollRunController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(
        private readonly PayrollCycleService $cycleService,
        private readonly PayrollComputationService $computationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = PayrollRun::with([
            'policy:id,name,cycle_type,incomplete_punch_policy,overtime_approval_mode',
            'group:id,name,code',
            'reviewer:id,name',
            'approver:id,name',
            'finalizer:id,name',
        ]);

        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('payroll_group_id')) {
            $query->where('payroll_group_id', (int) $request->query('payroll_group_id'));
        }
        if ($request->filled('period_year')) {
            $query->where('period_year', (int) $request->query('period_year'));
        }

        $perPage = (int) $request->query('per_page', 20);

        return response()->json($query->orderByDesc('period_end')->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->resolveTenantOrganizationId($request) ?? (int) ($request->user()?->organization_id ?? 0);
        if (! $orgId) {
            return response()->json(['message' => 'Organization context is required to create a payroll run.'], 422);
        }

        $validated = $request->validate([
            'payroll_policy_id' => [
                'nullable',
                'integer',
                Rule::exists('payroll_policies', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'payroll_group_id' => [
                'nullable',
                'integer',
                Rule::exists('payroll_groups', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'cycle_type' => ['nullable', 'in:monthly,bi-monthly,transition'],
            'period_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'cutoff_sequence' => ['nullable', 'integer', 'in:0,1,2,9'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'pay_date' => ['nullable', 'date'],
        ]);

        $group = ! empty($validated['payroll_group_id'])
            ? PayrollGroup::with('policy')->where('organization_id', $orgId)->findOrFail((int) $validated['payroll_group_id'])
            : null;

        $policy = ! empty($validated['payroll_policy_id'])
            ? PayrollPolicy::where('organization_id', $orgId)->findOrFail((int) $validated['payroll_policy_id'])
            : ($group?->policy ?? PayrollPolicy::where('organization_id', $orgId)->where('is_default', true)->first());

        if (! $policy) {
            $policy = PayrollPolicy::create([
                'organization_id' => $orgId,
                'name' => 'Default Organization Payroll Policy',
                'cycle_type' => PayrollPolicy::CYCLE_BIMONTHLY,
                'cutoff_1_end_day' => 15,
                'cutoff_2_end_day' => 31,
                'ot_multipliers' => PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
                'effective_from' => now()->toDateString(),
                'is_default' => true,
            ]);
        }

        $cycleType = $validated['cycle_type'] ?? $policy->cycle_type;
        $year = (int) $validated['period_year'];
        $month = (int) $validated['period_month'];
        $cutoffSeq = $cycleType === 'monthly'
            ? 0
            : (int) ($validated['cutoff_sequence'] ?? ($cycleType === 'transition' ? 9 : 1));

        if (! empty($validated['period_start']) && ! empty($validated['period_end'])) {
            $periodStart = Carbon::parse($validated['period_start'])->toDateString();
            $periodEnd = Carbon::parse($validated['period_end'])->toDateString();
            $payDate = ! empty($validated['pay_date'])
                ? Carbon::parse($validated['pay_date'])->toDateString()
                : Carbon::parse($periodEnd)->addDays(5)->toDateString();
        } elseif ($cycleType === 'transition') {
            return response()->json([
                'message' => 'period_start and period_end are required for transition payroll runs.',
                'errors' => ['period_start' => ['period_start and period_end are required for transition payroll runs.']],
            ], 422);
        } else {
            try {
                $resolved = $this->cycleService->resolvePeriod(
                    $cycleType,
                    $year,
                    $month,
                    $cutoffSeq,
                    $policy->cutoff_1_end_day,
                    $policy->cutoff_2_end_day,
                    $policy->pay_day_1,
                    $policy->pay_day_2
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            $periodStart = $resolved['period_start'];
            $periodEnd = $resolved['period_end'];
            $cutoffSeq = $cycleType === 'monthly'
                ? (int) $resolved['cutoff_sequence']
                : $cutoffSeq;
            $payDate = ! empty($validated['pay_date'])
                ? Carbon::parse($validated['pay_date'])->toDateString()
                : $resolved['pay_date'];
        }

        // Reject overlapping active (non-VOIDED, non-FAILED) payroll runs for the same (org, group)
        $overlapExists = PayrollRun::where('organization_id', $orgId)
            ->when(
                $group !== null,
                fn ($q) => $q->where('payroll_group_id', $group->id),
                fn ($q) => $q->whereNull('payroll_group_id')
            )
            ->whereNotIn('status', [PayrollRun::STATUS_VOIDED, PayrollRun::STATUS_FAILED])
            ->whereDate('period_start', '<=', $periodEnd)
            ->whereDate('period_end', '>=', $periodStart)
            ->exists();

        if ($overlapExists) {
            return response()->json([
                'message' => "An active payroll run already covers or overlaps {$periodStart} to {$periodEnd}.",
                'errors' => ['period_start' => ["Overlapping active payroll run exists for {$periodStart} to {$periodEnd}."]],
            ], 422);
        }

        $seqLabel = match ($cutoffSeq) {
            0 => 'M',
            9 => 'TR',
            default => "C{$cutoffSeq}",
        };
        $runCode = sprintf('PR-%04d%02d-%s-%s', $year, $month, $seqLabel, strtoupper(Str::random(4)));

        $run = PayrollRun::create([
            'organization_id' => $orgId,
            'payroll_policy_id' => $policy->id,
            'payroll_group_id' => $group?->id,
            'run_code' => $runCode,
            'cycle_type' => $cycleType,
            'period_year' => $year,
            'period_month' => $month,
            'cutoff_sequence' => $cutoffSeq,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'pay_date' => $payDate,
            'status' => PayrollRun::STATUS_DRAFT,
            'policy_snapshot' => [],
        ]);

        AuditService::log('payroll_run.created', $run, "Created payroll run {$run->run_code}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run created successfully.',
            'data' => $run->load(['policy', 'group']),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::with(['policy', 'group', 'reviewer:id,name', 'approver:id,name', 'finalizer:id,name', 'voider:id,name'])
            ->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $run,
        ]);
    }

    public function compute(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        if (! in_array($run->status, [PayrollRun::STATUS_DRAFT, PayrollRun::STATUS_COMPUTED, PayrollRun::STATUS_REVIEWED, PayrollRun::STATUS_FAILED], true)) {
            return response()->json([
                'message' => "Cannot compute payroll run in status '{$run->status}'.",
            ], 422);
        }

        ComputePayrollRunJob::dispatch($run->id);

        return response()->json([
            'success' => true,
            'message' => "Payroll computation queued for {$run->run_code}.",
            'data' => $run->fresh(['policy', 'group']),
        ], 202);
    }

    public function review(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        if ($run->status !== PayrollRun::STATUS_COMPUTED) {
            return response()->json([
                'message' => "Only COMPUTED payroll runs can be marked reviewed (current: {$run->status}).",
            ], 422);
        }

        $run->update([
            'status' => PayrollRun::STATUS_REVIEWED,
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ]);

        AuditService::log('payroll_run.reviewed', $run, "Reviewed payroll run {$run->run_code}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run marked as reviewed.',
            'data' => $run->fresh(['policy', 'group']),
        ]);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        if ($run->status !== PayrollRun::STATUS_REVIEWED) {
            return response()->json([
                'message' => "Only REVIEWED payroll runs can be approved (current: {$run->status}).",
            ], 422);
        }

        $run->update([
            'status' => PayrollRun::STATUS_APPROVED,
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
        ]);

        AuditService::log('payroll_run.approved', $run, "Approved payroll run {$run->run_code}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run approved.',
            'data' => $run->fresh(['policy', 'group']),
        ]);
    }

    public function reopen(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        if (! in_array($run->status, [PayrollRun::STATUS_REVIEWED, PayrollRun::STATUS_APPROVED], true)) {
            return response()->json([
                'message' => "Only REVIEWED or APPROVED runs can be reopened (current: {$run->status}).",
            ], 422);
        }

        $run->update([
            'status' => PayrollRun::STATUS_COMPUTED,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        AuditService::log('payroll_run.reopened', $run, "Reopened payroll run {$run->run_code}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run reopened for edits.',
            'data' => $run->fresh(['policy', 'group']),
        ]);
    }

    public function finalize(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        $finalized = $this->computationService->finalizeRun($run, $request->user());
        AuditService::log('payroll_run.finalized', $finalized, "Finalized payroll run {$finalized->run_code}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run finalized, attendance records locked, and payslips issued.',
            'data' => $finalized,
        ]);
    }

    public function markPaid(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        if ($run->status !== PayrollRun::STATUS_FINALIZED) {
            return response()->json([
                'message' => "Only FINALIZED payroll runs can be marked as paid (current: {$run->status}).",
            ], 422);
        }

        $run->update([
            'status' => PayrollRun::STATUS_PAID,
            'paid_at' => now(),
        ]);

        AuditService::log('payroll_run.paid', $run, "Marked payroll run {$run->run_code} as PAID");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run marked as paid.',
            'data' => $run->fresh(['policy', 'group']),
        ]);
    }

    public function void(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $voided = $this->computationService->voidRun($run, $request->user(), trim($validated['void_reason']));
        AuditService::log('payroll_run.voided', $voided, "Voided payroll run {$voided->run_code}: {$validated['void_reason']}");

        return response()->json([
            'success' => true,
            'message' => 'Payroll run voided and attendance locks / balances restored.',
            'data' => $voided,
        ]);
    }

    public function items(Request $request, int $id): JsonResponse
    {
        $run = PayrollRun::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        $query = PayrollItem::with([
            'employee.department:id,name',
            'employee.designation:id,name',
            'lines',
            'payslip:id,payroll_item_id,payslip_number',
        ])->where('payroll_run_id', $run->id);

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->whereHas('employee', function ($q) use ($search, $like) {
                $q->where('first_name', $like, "%{$search}%")
                    ->orWhere('last_name', $like, "%{$search}%")
                    ->orWhere('employee_code', $like, "%{$search}%");
            });
        }

        if ($request->boolean('anomalies_only')) {
            if (DB::getDriverName() === 'pgsql') {
                $query->whereRaw("anomaly_flags::text <> '[]'");
            } else {
                $query->where('anomaly_flags', '!=', '[]');
            }
        }

        $perPage = (int) $request->query('per_page', 50);

        return response()->json($query->orderBy('id')->paginate($perPage));
    }

    public function export(Request $request, int $id): StreamedResponse|JsonResponse
    {
        $run = PayrollRun::with(['organization', 'policy', 'group'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $run->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to payroll run outside your organization.'], 403);
        }

        $format = strtolower((string) $request->query('format', 'csv'));
        $items = PayrollItem::with(['employee.department:id,name', 'employee.designation:id,name', 'lines'])
            ->where('payroll_run_id', $run->id)
            ->orderBy('id')
            ->get();

        if ($format === 'json') {
            return response()->json([
                'success' => true,
                'run' => $run,
                'items' => $items,
            ]);
        }

        $headersRow = [
            'Employee Code',
            'Employee Name',
            'Department',
            'Pay Basis',
            'Base Rate',
            'Daily Rate',
            'Hourly Rate',
            'Scheduled Days',
            'Present Days',
            'Half Days',
            'Paid Leave Days',
            'Absent Days',
            'Payable Days',
            'Late (min)',
            'Undertime (min)',
            'OT (min)',
            'ND (min)',
            'Basic Pay',
            'Overtime Pay',
            'Holiday/Rest Pay',
            'Night Diff Pay',
            'Allowances',
            'Adjustments Net',
            'Gross Pay',
            'Late Deduction',
            'Undertime Deduction',
            'Absence Deduction',
            'Statutory',
            'Tax',
            'Other Deductions',
            'Total Deductions',
            'Net Pay',
            'Arrears Carried',
        ];

        $mapRow = function (PayrollItem $item): array {
            $emp = $item->employee;

            return [
                $emp?->employee_code ?? '',
                trim(($emp?->first_name ?? '') . ' ' . ($emp?->last_name ?? '')),
                $emp?->department?->name ?? 'General',
                $item->pay_basis,
                $item->base_rate,
                $item->daily_rate,
                $item->hourly_rate,
                $item->scheduled_days,
                $item->present_days,
                $item->half_days,
                $item->paid_leave_days,
                $item->absent_days,
                $item->payable_days,
                $item->late_minutes,
                $item->undertime_minutes,
                $item->overtime_minutes,
                $item->night_diff_minutes,
                $item->basic_pay,
                $item->overtime_pay,
                $item->holiday_rest_pay,
                $item->night_diff_pay,
                $item->allowances_total,
                $item->adjustments_net,
                $item->gross_pay,
                $item->late_deduction,
                $item->undertime_deduction,
                $item->absence_deduction,
                $item->statutory_deductions,
                $item->tax_deduction,
                $item->other_deductions,
                $item->total_deductions,
                $item->net_pay,
                $item->arrears_carried_over,
            ];
        };

        if ($format === 'xlsx' && class_exists(Spreadsheet::class)) {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Payroll Ledger');
            $sheet->fromArray(CsvSanitizer::sanitizeRow($headersRow), null, 'A1');

            $rowIdx = 2;
            foreach ($items as $item) {
                $sheet->fromArray(CsvSanitizer::sanitizeRow($mapRow($item)), null, "A{$rowIdx}");
                $rowIdx++;
            }

            $filename = "payroll_ledger_{$run->run_code}.xlsx";

            return response()->streamDownload(function () use ($spreadsheet) {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        $filename = "payroll_ledger_{$run->run_code}.csv";

        return response()->stream(function () use ($headersRow, $items, $mapRow) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headersRow);
            foreach ($items as $item) {
                fputcsv($handle, CsvSanitizer::sanitizeRow($mapRow($item)));
            }
            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
