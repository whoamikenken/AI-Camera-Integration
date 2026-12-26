<?php

namespace Tests\Feature;

use App\Jobs\FinalizePayrollRunJob;
use App\Jobs\GeneratePayslipPdfJob;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\EmployeePayComponent;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\PayComponent;
use App\Models\PayrollItem;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Shift;
use App\Models\User;
use App\Services\PayrollComputationService;
use App\Services\PayslipPdfService;
use Database\Seeders\PayrollStatutorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class Phase8PayrollPerfTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private User $hrUser;
    private PayrollPolicy $policy;
    private Shift $dayShift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);
        $this->seed(PayrollStatutorySeeder::class);

        $this->org = Organization::firstOrFail();
        $this->admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->hrUser = User::where('email', 'hr@camera.hub')->firstOrFail();

        $this->dayShift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Day Shift Perf',
            'code' => 'DAY-P8',
            'shift_start' => '09:00:00',
            'shift_end' => '18:00:00',
            'grace_period_minutes' => 0,
            'early_out_threshold_minutes' => 0,
            'half_day_threshold_hours' => 4.0,
            'min_hours_full_day' => 8.0,
            'is_overnight' => false,
            'break_duration_minutes' => 60,
            'is_flexible' => false,
            'is_active' => true,
        ]);

        $this->policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Phase 8 Policy',
            'cycle_type' => 'bi-monthly',
            'cutoff_1_end_day' => 15,
            'cutoff_2_end_day' => 31,
            'working_days_per_year' => 261,
            'rate_divisor_mode' => 'working_days_per_year',
            'standard_hours_per_day' => 8.00,
            'min_net_pay_floor' => 0.00,
            'tax_regime' => 'PH_TRAIN_2023',
            'incomplete_punch_policy' => 'block_run',
            'overtime_approval_mode' => 'pre_approved_only',
            'ot_multipliers' => PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
            'effective_from' => '2025-01-01',
            'is_default' => true,
        ]);
    }

    /**
     * Tasks 8.1, 8.5, 8.13: PayrollExportController uses lazy(250) with eager loading,
     * eliminates 3x redundant eligibleEmployeesQuery() & Schema::hasColumn() checks,
     * and avoids non-SARGable whereDate() expressions.
     */
    public function test_payroll_export_avoids_n_plus_one_redundant_queries_and_schema_checks(): void
    {
        $depts = [];
        $desigs = [];
        for ($i = 1; $i <= 3; $i++) {
            $depts[] = Department::create([
                'organization_id' => $this->org->id,
                'name' => "Dept {$i}",
                'code' => "DPT-P8-{$i}",
            ]);
            $desigs[] = Designation::create([
                'organization_id' => $this->org->id,
                'name' => "Role {$i}",
                'code' => "DSG-P8-{$i}",
            ]);
        }

        $unpaidLeaveType = LeaveType::create([
            'organization_id' => $this->org->id,
            'name' => 'Unpaid Leave P8',
            'code' => 'UL-P8',
            'max_days_per_year' => 30,
            'is_paid' => false,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $emp = Employee::create([
                'organization_id' => $this->org->id,
                'department_id' => $depts[$i % 3]->id,
                'designation_id' => $desigs[$i % 3]->id,
                'shift_id' => $this->dayShift->id,
                'employee_code' => sprintf('EMP-P8-%03d', $i),
                'first_name' => "Worker{$i}",
                'last_name' => 'Perf',
                'employment_status' => 'active',
                'date_of_joining' => '2026-02-28',
            ]);

            AttendanceRecord::create([
                'employee_id' => $emp->id,
                'date' => '2026-02-28',
                'status' => $i === 1 ? 'on_leave' : 'present',
                'total_work_hours' => $i === 1 ? 0.0 : 8.0,
                'undertime_minutes' => 15,
                'night_diff_minutes' => 60,
            ]);

            if ($i === 1) {
                LeaveRequest::create([
                    'employee_id' => $emp->id,
                    'leave_type_id' => $unpaidLeaveType->id,
                    'start_date' => '2026-02-28',
                    'end_date' => '2026-02-28',
                    'total_days' => 1.0,
                    'day_portion' => 'first_half',
                    'status' => 'approved',
                ]);
            }
        }

        // 1. JSON streaming export
        DB::flushQueryLog();
        DB::enableQueryLog();

        $jsonResp = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/payroll/export?month=2&year=2026&format=json');
        $jsonResp->assertOk();
        $decoded = json_decode($jsonResp->streamedContent(), true);

        $jsonQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(12, $decoded['total_employees']);
        $this->assertCount(12, $decoded['data']);
        $firstRow = collect($decoded['data'])->firstWhere('employee_code', 'EMP-P8-001');
        $this->assertEquals(0.5, $firstRow['unpaid_leave_days']);
        $this->assertSame('Dept 2', $firstRow['department']);
        $this->assertSame('Role 2', $firstRow['designation']);
        $this->assertEquals(15, $firstRow['undertime_minutes']);
        $this->assertEquals(60, $firstRow['night_diff_minutes']);

        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($jsonQueries, '/from\s+["`]?departments["`]?/i'));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($jsonQueries, '/from\s+["`]?designations["`]?/i'));
        $this->assertSame(0, $this->countQueriesMatching($jsonQueries, '/pragma_table_info|information_schema/i'));
        $this->assertSame(0, $this->countQueriesMatching($jsonQueries, '/select\s+count\(\*\)\s+as\s+aggregate.*from\s+["`]?employees["`]?/i'));
        $this->assertSame(0, $this->countQueriesMatching($jsonQueries, '/strftime\(/i'));

        // 2. CSV streaming export
        DB::flushQueryLog();
        DB::enableQueryLog();

        $csvResp = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/payroll/export?month=2&year=2026&format=csv');
        $csvResp->assertOk();
        $csvContent = $csvResp->streamedContent();

        $csvQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('EMP-P8-001', $csvContent);
        $this->assertStringContainsString('EMP-P8-012', $csvContent);
        $this->assertSame(1, $this->countQueriesMatching($csvQueries, '/from\s+["`]?employees["`]?/i'));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($csvQueries, '/from\s+["`]?departments["`]?/i'));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($csvQueries, '/from\s+["`]?designations["`]?/i'));
        $this->assertSame(0, $this->countQueriesMatching($csvQueries, '/pragma_table_info|information_schema/i'));
        $this->assertSame(0, $this->countQueriesMatching($csvQueries, '/strftime\(/i'));
    }

    /**
     * Task 8.5: PayslipController::index() filters ?year= using SARGable range predicates
     * (no whereYear / strftime / EXTRACT) and handles year-boundary dates accurately.
     */
    public function test_payslip_index_year_filter_is_sargable_and_accurate_at_boundaries(): void
    {
        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-PS-YR',
            'first_name' => 'Boundary',
            'last_name' => 'Tester',
            'employment_status' => 'active',
        ]);

        $periods = [
            ['2025-12-16', '2025-12-31', 2025, 12, 2, 'PS-2025-BOUND'],
            ['2026-01-01', '2026-01-15', 2026, 1, 1, 'PS-2026-START'],
            ['2026-12-16', '2026-12-31', 2026, 12, 2, 'PS-2026-END'],
            ['2027-01-01', '2027-01-15', 2027, 1, 1, 'PS-2027-BOUND'],
        ];

        foreach ($periods as $idx => [$start, $end, $yr, $mo, $seq, $psNum]) {
            $run = PayrollRun::create([
                'organization_id' => $this->org->id,
                'payroll_policy_id' => $this->policy->id,
                'run_code' => "PR-YR-{$idx}",
                'cycle_type' => 'bi-monthly',
                'period_year' => $yr,
                'period_month' => $mo,
                'cutoff_sequence' => $seq,
                'period_start' => $start,
                'period_end' => $end,
                'status' => PayrollRun::STATUS_FINALIZED,
            ]);

            $item = PayrollItem::create([
                'payroll_run_id' => $run->id,
                'employee_id' => $emp->id,
                'pay_basis' => 'monthly',
                'base_rate' => 20000,
                'daily_rate' => 1000,
                'hourly_rate' => 125,
                'gross_pay' => 10000,
                'net_pay' => 9500,
                'status' => 'LOCKED',
            ]);

            Payslip::create([
                'payroll_run_id' => $run->id,
                'payroll_item_id' => $item->id,
                'employee_id' => $emp->id,
                'payslip_number' => $psNum,
                'period_start' => $start,
                'period_end' => $end,
                'snapshot_payload' => ['totals' => ['net_pay' => 9500]],
                'published_at' => now(),
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/payslips?year=2026');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertOk();
        $numbers = collect($res->json('data'))->pluck('payslip_number')->sort()->values()->all();
        $this->assertSame(['PS-2026-END', 'PS-2026-START'], $numbers);
        $this->assertSame(0, $this->countQueriesMatching($queries, '/strftime\(|extract\s*\(/i'));
    }

    /**
     * Task 8.8: PayrollRunController::finalize() validates synchronously and dispatches
     * FinalizePayrollRunJob returning 202 Accepted.
     */
    public function test_finalize_endpoint_returns_202_and_dispatches_job_after_sync_validation(): void
    {
        Queue::fake();

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-ASYNC-FIN',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 9,
            'cutoff_sequence' => 1,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-15',
            'status' => PayrollRun::STATUS_DRAFT,
        ]);

        // Precondition check fails synchronously before queueing
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$run->id}/finalize")
            ->assertStatus(422);
        Queue::assertNothingPushed();

        // Once APPROVED with 0 blocking anomalies, returns 202 and dispatches FinalizePayrollRunJob
        $run->update(['status' => PayrollRun::STATUS_APPROVED]);

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$run->id}/finalize")
            ->assertStatus(202)
            ->assertJsonPath('success', true);

        Queue::assertPushedOn('payroll-compute', FinalizePayrollRunJob::class, function (FinalizePayrollRunJob $job) use ($run) {
            return $job->payrollRunId === $run->id && $job->actorUserId === $this->hrUser->id;
        });
    }

    /**
     * Task 8.8: finalizeRun() pre-aggregates YTD in one GROUP BY query, bulk-locks items,
     * bulk-inserts payslips, decouples PDF rendering into GeneratePayslipPdfJob outside the
     * DB transaction, and bulk-inserts employee notifications.
     */
    public function test_finalize_run_batches_writes_preaggregates_ytd_and_decouples_pdf_jobs(): void
    {
        Storage::fake('local');

        $loanComp = PayComponent::create([
            'organization_id' => $this->org->id,
            'code' => 'P8_LOAN',
            'name' => 'Phase 8 Loan',
            'category' => 'deduction_loan',
            'calculation_type' => 'fixed',
            'default_amount' => 500.00,
            'is_taxable' => false,
            'bimonthly_split_rule' => 'full_each_cutoff',
            'is_active' => true,
        ]);

        $employees = [];
        $loans = [];
        for ($i = 1; $i <= 6; $i++) {
            $user = User::create([
                'name' => "Batch Emp {$i}",
                'email' => "batch.emp{$i}@camera.hub",
                'password' => 'password',
                'organization_id' => $this->org->id,
                'is_active' => true,
            ]);
            $user->assignRole('employee');

            $emp = Employee::create([
                'organization_id' => $this->org->id,
                'user_id' => $user->id,
                'shift_id' => $this->dayShift->id,
                'employee_code' => sprintf('EMP-FIN-%02d', $i),
                'first_name' => "Batch{$i}",
                'last_name' => 'User',
                'employment_status' => 'active',
                'date_of_joining' => '2025-01-01',
            ]);

            EmployeeCompensationProfile::create([
                'employee_id' => $emp->id,
                'pay_basis' => 'monthly',
                'base_rate' => 24000.00 + ($i * 1000.00),
                'tax_status' => 'exempt',
                'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
                'effective_from' => '2025-01-01',
                'is_active' => true,
            ]);

            $loans[$emp->id] = EmployeePayComponent::create([
                'employee_id' => $emp->id,
                'pay_component_id' => $loanComp->id,
                'amount_or_rate' => 500.00,
                'remaining_balance' => 3000.00,
                'effective_from' => '2025-01-01',
                'is_active' => true,
            ]);

            foreach (['2026-05-04', '2026-05-05', '2026-05-18', '2026-05-19'] as $d) {
                AttendanceRecord::create([
                    'employee_id' => $emp->id,
                    'date' => $d,
                    'shift_id' => $this->dayShift->id,
                    'status' => 'present',
                    'total_work_hours' => 8.0,
                    'worked_minutes' => 480,
                    'work_day_type' => 'regular',
                ]);
            }

            $employees[] = $emp;
        }

        // First cutoff finalized to populate prior YTD totals
        $run1 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-P8-C1',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 5,
            'cutoff_sequence' => 1,
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-15',
            'status' => PayrollRun::STATUS_DRAFT,
        ]);

        Queue::fake([GeneratePayslipPdfJob::class]);
        $service = app(PayrollComputationService::class);
        $service->computeRun($run1);
        $run1->update(['status' => PayrollRun::STATUS_APPROVED]);
        $service->finalizeRun($run1->fresh(), $this->admin);

        // Second cutoff: ensure zero synchronous PDF rendering and batched SQL writes
        $pdfSpy = Mockery::mock(PayslipPdfService::class);
        $pdfSpy->shouldNotReceive('storePdf');
        $pdfSpy->shouldNotReceive('renderPdfBinary');
        $this->app->instance(PayslipPdfService::class, $pdfSpy);

        $run2 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-P8-C2',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 5,
            'cutoff_sequence' => 2,
            'period_start' => '2026-05-16',
            'period_end' => '2026-05-31',
            'status' => PayrollRun::STATUS_DRAFT,
        ]);

        $serviceWithSpy = app(PayrollComputationService::class);
        $serviceWithSpy->computeRun($run2);
        $run2->update(['status' => PayrollRun::STATUS_APPROVED]);

        Queue::fake([GeneratePayslipPdfJob::class]);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $serviceWithSpy->finalizeRun($run2->fresh(), $this->admin);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 1 grouped YTD query, 1 bulk payroll_items update, 1 bulk payslips insert, 1 bulk notifications insert
        $this->assertSame(1, $this->countQueriesMatching($queries, '/group\s+by\s+["`]?payroll_items["`]?\.["`]?employee_id["`]?/i'));
        $this->assertSame(1, $this->countQueriesMatching($queries, '/update\s+["`]?payroll_items["`]?\s+set\s+["`]?status["`]?/i'));
        $this->assertSame(1, $this->countQueriesMatching($queries, '/insert\s+into\s+["`]?payslips["`]?/i'));
        $this->assertSame(1, $this->countQueriesMatching($queries, '/insert\s+into\s+["`]?notifications["`]?/i'));
        $this->assertSame(0, $this->countQueriesMatching($queries, '/strftime\(/i'));

        // Verify 6 async GeneratePayslipPdfJob jobs dispatched
        Queue::assertPushedOn('payroll-compute', GeneratePayslipPdfJob::class);
        Queue::assertPushed(GeneratePayslipPdfJob::class, 6);

        // Verify YTD totals equal C1 + C2 for each employee and loan balance decremented twice (3000 - 500 - 500 = 2000)
        foreach ($employees as $emp) {
            $item1 = PayrollItem::where('payroll_run_id', $run1->id)->where('employee_id', $emp->id)->firstOrFail();
            $item2 = PayrollItem::where('payroll_run_id', $run2->id)->where('employee_id', $emp->id)->firstOrFail();
            $ps2 = Payslip::where('payroll_run_id', $run2->id)->where('employee_id', $emp->id)->firstOrFail();

            $this->assertSame('LOCKED', $item2->status);
            $this->assertNull($ps2->pdf_storage_path);
            $this->assertEquals(
                round($item1->gross_pay + $item2->gross_pay, 2),
                $ps2->snapshot_payload['ytd_summary']['ytd_gross']
            );
            $this->assertEquals(
                round($item1->net_pay + $item2->net_pay, 2),
                $ps2->snapshot_payload['ytd_summary']['ytd_net']
            );
            $this->assertEquals(2000.00, (float) $loans[$emp->id]->fresh()->remaining_balance);
        }

        // Verify GeneratePayslipPdfJob renders and persists PDF to local storage
        $firstPayslip = Payslip::where('payroll_run_id', $run2->id)->firstOrFail();
        (new GeneratePayslipPdfJob($firstPayslip->id))->handle(new PayslipPdfService);
        $firstPayslip->refresh();
        $this->assertNotNull($firstPayslip->pdf_storage_path);
        Storage::disk('local')->assertExists($firstPayslip->pdf_storage_path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($firstPayslip->pdf_storage_path));
    }

    /**
     * Task 8.9: PayrollRunController::export() streams CSV/JSON/XLSX via lazy(250),
     * drops unused 'lines' eager load for CSV & XLSX, and produces valid streamed XLSX.
     */
    public function test_payroll_run_export_streams_and_omits_lines_for_csv_and_xlsx(): void
    {
        $dept = Department::create([
            'organization_id' => $this->org->id,
            'name' => 'Engineering',
            'code' => 'ENG-P8',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $emp = Employee::create([
                'organization_id' => $this->org->id,
                'department_id' => $dept->id,
                'shift_id' => $this->dayShift->id,
                'employee_code' => sprintf('EMP-EXP-%02d', $i),
                'first_name' => "Exp{$i}",
                'last_name' => 'Staff',
                'employment_status' => 'active',
                'date_of_joining' => '2025-01-01',
            ]);

            EmployeeCompensationProfile::create([
                'employee_id' => $emp->id,
                'pay_basis' => 'monthly',
                'base_rate' => 30000.00,
                'tax_status' => 'exempt',
                'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
                'effective_from' => '2025-01-01',
                'is_active' => true,
            ]);

            AttendanceRecord::create([
                'employee_id' => $emp->id,
                'date' => '2026-10-05',
                'shift_id' => $this->dayShift->id,
                'status' => 'present',
                'total_work_hours' => 8.0,
                'worked_minutes' => 480,
                'work_day_type' => 'regular',
            ]);
        }

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-EXP-P8',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 10,
            'cutoff_sequence' => 1,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-15',
            'status' => PayrollRun::STATUS_DRAFT,
        ]);

        app(PayrollComputationService::class)->computeRun($run);

        // 1. CSV export must NOT query payroll_item_lines
        DB::flushQueryLog();
        DB::enableQueryLog();
        $csvRes = $this->actingAs($this->hrUser, 'sanctum')
            ->get("/api/payroll/runs/{$run->id}/export?format=csv");
        $csvRes->assertOk();
        $csvBody = $csvRes->streamedContent();
        $csvQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('EMP-EXP-01', $csvBody);
        $this->assertStringContainsString('EMP-EXP-05', $csvBody);
        $this->assertSame(0, $this->countQueriesMatching($csvQueries, '/from\s+["`]?payroll_item_lines["`]?/i'));

        // 2. XLSX export must NOT query payroll_item_lines and must produce a valid workbook
        DB::flushQueryLog();
        DB::enableQueryLog();
        $xlsxRes = $this->actingAs($this->hrUser, 'sanctum')
            ->get("/api/payroll/runs/{$run->id}/export?format=xlsx");
        $xlsxRes->assertOk();
        $xlsxBytes = $xlsxRes->streamedContent();
        $xlsxQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(0, $this->countQueriesMatching($xlsxQueries, '/from\s+["`]?payroll_item_lines["`]?/i'));
        $this->assertStringStartsWith('PK', $xlsxBytes);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_p8_xlsx_') . '.xlsx';
        file_put_contents($tmpXlsx, $xlsxBytes);
        try {
            $spreadsheet = IOFactory::load($tmpXlsx);
            $sheet = $spreadsheet->getActiveSheet();
            $this->assertSame('Payroll Ledger', $sheet->getTitle());
            $this->assertSame('Employee Code', (string) $sheet->getCell('A1')->getValue());
            $this->assertSame('EMP-EXP-01', (string) $sheet->getCell('A2')->getValue());
            $this->assertSame('Engineering', (string) $sheet->getCell('C2')->getValue());
            $this->assertSame('EMP-EXP-05', (string) $sheet->getCell('A6')->getValue());
            $this->assertGreaterThan(0, (float) $sheet->getCell('AF2')->getValue());
            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($tmpXlsx);
        }

        // 3. JSON export streams valid JSON including lines
        $jsonRes = $this->actingAs($this->hrUser, 'sanctum')
            ->get("/api/payroll/runs/{$run->id}/export?format=json");
        $jsonRes->assertOk();
        $decoded = json_decode($jsonRes->streamedContent(), true);
        $this->assertTrue($decoded['success']);
        $this->assertCount(5, $decoded['items']);
        $this->assertArrayHasKey('lines', $decoded['items'][0]);
    }

    /**
     * Task 8.13: PayslipController::download() persists newly rendered PDFs via storePdf()
     * and streams subsequent downloads from storage without re-rendering.
     */
    public function test_payslip_download_persists_pdf_and_streams_cached_file_on_subsequent_requests(): void
    {
        Storage::fake('local');

        $empUser = User::where('email', 'employee@camera.hub')->firstOrFail();
        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $empUser->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-PDF-01',
            'first_name' => 'Pdf',
            'last_name' => 'Owner',
            'employment_status' => 'active',
        ]);

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-PDF-CACHE',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 11,
            'cutoff_sequence' => 1,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-15',
            'status' => PayrollRun::STATUS_FINALIZED,
        ]);

        $item = PayrollItem::create([
            'payroll_run_id' => $run->id,
            'employee_id' => $emp->id,
            'pay_basis' => 'monthly',
            'base_rate' => 20000,
            'daily_rate' => 1000,
            'hourly_rate' => 125,
            'gross_pay' => 10000,
            'net_pay' => 9500,
            'status' => 'LOCKED',
        ]);

        $payslip = Payslip::create([
            'payroll_run_id' => $run->id,
            'payroll_item_id' => $item->id,
            'employee_id' => $emp->id,
            'payslip_number' => 'PS-202611-0001-EMP-PDF-01',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-15',
            'snapshot_payload' => [
                'company' => ['name' => $this->org->name],
                'run' => ['run_code' => $run->run_code, 'period_start' => '2026-11-01', 'period_end' => '2026-11-15'],
                'employee' => ['employee_code' => 'EMP-PDF-01', 'full_name' => 'Pdf Owner', 'currency' => 'PHP'],
                'earnings' => [],
                'deductions' => [],
                'totals' => ['gross_pay' => 10000, 'total_deductions' => 500, 'net_pay' => 9500],
                'ytd_summary' => ['ytd_gross' => 10000, 'ytd_tax' => 0, 'ytd_net' => 9500],
            ],
            'pdf_storage_path' => null,
            'published_at' => now(),
        ]);

        $realService = new PayslipPdfService;
        $renderCalls = 0;
        $mockPdfService = Mockery::mock(PayslipPdfService::class);
        $mockPdfService->shouldReceive('storePdf')
            ->once()
            ->andReturnUsing(function (Payslip $ps) use ($realService, &$renderCalls) {
                $renderCalls++;

                return $realService->storePdf($ps);
            });
        $mockPdfService->shouldNotReceive('renderPdfBinary');
        $this->app->instance(PayslipPdfService::class, $mockPdfService);

        // First download: renders once via storePdf(), persists pdf_storage_path, and returns PDF bytes
        $res1 = $this->actingAs($empUser, 'sanctum')
            ->get("/api/payslips/{$payslip->id}/download");
        $res1->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res1->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $res1->streamedContent());

        $payslip->refresh();
        $this->assertSame("payslips/{$payslip->payslip_number}.pdf", $payslip->pdf_storage_path);
        Storage::disk('local')->assertExists($payslip->pdf_storage_path);
        $this->assertSame(1, $renderCalls);

        // Second download: streams directly from local disk without re-rendering
        $res2 = $this->actingAs($empUser, 'sanctum')
            ->get("/api/payslips/{$payslip->id}/download");
        $res2->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res2->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $res2->streamedContent());
        $this->assertSame(1, $renderCalls);
    }

    /**
     * @param  array<int, array<string, mixed>>  $queries
     */
    private function countQueriesMatching(array $queries, string $pattern): int
    {
        $count = 0;
        foreach ($queries as $entry) {
            if (preg_match($pattern, (string) ($entry['query'] ?? ''))) {
                $count++;
            }
        }

        return $count;
    }
}
