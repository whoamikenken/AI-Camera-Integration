<?php

namespace Tests\Feature;

use App\Jobs\DistributePayrollPayslipsJob;
use App\Jobs\SendAdminBotNotificationJob;
use App\Mail\PayslipDistributedMail;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\Organization;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\PayslipPdfService;
use Database\Seeders\PayrollStatutorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PayrollDisbursementAndDistributionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $otherOrg;

    private User $admin;

    private User $hrUser;

    private User $otherOrgAdmin;

    private User $empUser;

    private Employee $emp1;

    private Employee $emp2;

    private EmployeeCompensationProfile $profile1;

    private EmployeeCompensationProfile $profile2;

    private PayrollPolicy $policy;

    private PayrollRun $finalizedRun;

    private PayrollRun $draftRun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);
        $this->seed(PayrollStatutorySeeder::class);

        $this->org = Organization::firstOrFail();
        $this->otherOrg = Organization::create([
            'name' => 'Other Tenant Corp',
            'code' => 'OTHER-CORP',
            'is_active' => true,
        ]);

        $this->admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->hrUser = User::where('email', 'hr@camera.hub')->firstOrFail();
        $this->empUser = User::where('email', 'employee@camera.hub')->firstOrFail();

        $this->otherOrgAdmin = User::create([
            'name' => 'Other Tenant HR',
            'email' => 'hr@othercorp.test',
            'password' => 'password',
            'organization_id' => $this->otherOrg->id,
            'is_active' => true,
        ]);
        $this->otherOrgAdmin->assignRole('hr-manager');

        $empUser2 = User::create([
            'name' => 'Maria Santos',
            'email' => 'maria.santos@camera.hub',
            'password' => 'password',
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $empUser2->assignRole('employee');

        $this->emp1 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->empUser->id,
            'employee_code' => 'EMP-9001',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'work_email' => 'juan.delacruz@camera.hub',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'date_of_joining' => '2025-01-01',
        ]);

        $this->emp2 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $empUser2->id,
            'employee_code' => 'EMP-9002',
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'work_email' => 'maria.santos@camera.hub',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'date_of_joining' => '2025-01-01',
        ]);

        $this->profile1 = EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 30000.00,
            'currency' => 'PHP',
            'tax_status' => 'standard',
            'statutory_profile' => ['sss' => true, 'philhealth' => true, 'pagibig' => true],
            'sss_number' => '34-1234567-8',
            'philhealth_number' => '12-345678901-2',
            'pagibig_number' => '1234-5678-9012',
            'tin_number' => '123-456-789-000',
            'payment_method' => 'bank_transfer',
            'bank_name' => 'BDO Unibank',
            'bank_account_number' => '001234567890',
            'bank_account_name' => 'Juan Dela Cruz',
            'bank_account_last4' => '7890',
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $this->profile2 = EmployeeCompensationProfile::create([
            'employee_id' => $this->emp2->id,
            'pay_basis' => 'monthly',
            'base_rate' => 25000.00,
            'currency' => 'PHP',
            'tax_status' => 'standard',
            'statutory_profile' => ['sss' => true, 'philhealth' => true, 'pagibig' => true],
            'sss_number' => '34-7654321-0',
            'philhealth_number' => '12-987654321-0',
            'pagibig_number' => '9876-5432-1098',
            'tin_number' => '987-654-321-000',
            'payment_method' => 'bank_transfer',
            'bank_name' => 'BPI',
            'bank_account_number' => '009876543210',
            'bank_account_name' => 'Maria Santos',
            'bank_account_last4' => '3210',
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $this->policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Test Bi-Monthly Policy',
            'cycle_type' => 'bi-monthly',
            'cutoff_1_end_day' => 15,
            'cutoff_2_end_day' => 31,
            'effective_from' => '2025-01-01',
            'is_default' => true,
        ]);

        $this->finalizedRun = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-202603-C1-TEST',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 3,
            'cutoff_sequence' => 1,
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-15',
            'pay_date' => '2026-03-20',
            'status' => PayrollRun::STATUS_FINALIZED,
            'total_employees' => 2,
            'total_gross_pay' => 27500.00,
            'total_deductions' => 2950.00,
            'total_net_pay' => 24550.00,
            'finalized_by' => $this->admin->id,
            'finalized_at' => now(),
        ]);

        $item1 = PayrollItem::create([
            'payroll_run_id' => $this->finalizedRun->id,
            'employee_id' => $this->emp1->id,
            'compensation_profile_id' => $this->profile1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 30000.00,
            'daily_rate' => 1379.3103,
            'hourly_rate' => 172.4138,
            'basic_pay' => 15000.00,
            'gross_pay' => 15000.00,
            'statutory_deductions' => 1150.00,
            'tax_deduction' => 500.00,
            'total_deductions' => 1650.00,
            'net_pay' => 13350.00,
            'status' => 'LOCKED',
        ]);

        PayrollItemLine::insert([
            [
                'payroll_item_id' => $item1->id,
                'line_type' => 'DEDUCTION',
                'code' => 'SSS',
                'description' => 'SSS Contribution (EE)',
                'quantity' => 1,
                'rate' => 675.00,
                'multiplier' => 1,
                'amount' => 675.00,
                'is_taxable' => false,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item1->id,
                'line_type' => 'DEDUCTION',
                'code' => 'PHILHEALTH',
                'description' => 'PhilHealth Contribution (EE)',
                'quantity' => 1,
                'rate' => 375.00,
                'multiplier' => 1,
                'amount' => 375.00,
                'is_taxable' => false,
                'sort_order' => 11,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item1->id,
                'line_type' => 'DEDUCTION',
                'code' => 'PAGIBIG',
                'description' => 'Pag-IBIG Contribution (EE)',
                'quantity' => 1,
                'rate' => 100.00,
                'multiplier' => 1,
                'amount' => 100.00,
                'is_taxable' => false,
                'sort_order' => 12,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item1->id,
                'line_type' => 'DEDUCTION',
                'code' => 'WITHHOLDING_TAX',
                'description' => 'Withholding Tax (PH_TRAIN_2023)',
                'quantity' => 1,
                'rate' => 500.00,
                'multiplier' => 1,
                'amount' => 500.00,
                'is_taxable' => false,
                'sort_order' => 13,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $item2 = PayrollItem::create([
            'payroll_run_id' => $this->finalizedRun->id,
            'employee_id' => $this->emp2->id,
            'compensation_profile_id' => $this->profile2->id,
            'pay_basis' => 'monthly',
            'base_rate' => 25000.00,
            'daily_rate' => 1149.4253,
            'hourly_rate' => 143.6782,
            'basic_pay' => 12500.00,
            'gross_pay' => 12500.00,
            'statutory_deductions' => 1000.00,
            'tax_deduction' => 300.00,
            'total_deductions' => 1300.00,
            'net_pay' => 11200.00,
            'status' => 'LOCKED',
        ]);

        PayrollItemLine::insert([
            [
                'payroll_item_id' => $item2->id,
                'line_type' => 'DEDUCTION',
                'code' => 'SSS',
                'description' => 'SSS Contribution (EE)',
                'quantity' => 1,
                'rate' => 562.50,
                'multiplier' => 1,
                'amount' => 562.50,
                'is_taxable' => false,
                'sort_order' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item2->id,
                'line_type' => 'DEDUCTION',
                'code' => 'PHILHEALTH',
                'description' => 'PhilHealth Contribution (EE)',
                'quantity' => 1,
                'rate' => 337.50,
                'multiplier' => 1,
                'amount' => 337.50,
                'is_taxable' => false,
                'sort_order' => 11,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item2->id,
                'line_type' => 'DEDUCTION',
                'code' => 'PAGIBIG',
                'description' => 'Pag-IBIG Contribution (EE)',
                'quantity' => 1,
                'rate' => 100.00,
                'multiplier' => 1,
                'amount' => 100.00,
                'is_taxable' => false,
                'sort_order' => 12,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'payroll_item_id' => $item2->id,
                'line_type' => 'DEDUCTION',
                'code' => 'WITHHOLDING_TAX',
                'description' => 'Withholding Tax (PH_TRAIN_2023)',
                'quantity' => 1,
                'rate' => 300.00,
                'multiplier' => 1,
                'amount' => 300.00,
                'is_taxable' => false,
                'sort_order' => 13,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Payslip::create([
            'payroll_run_id' => $this->finalizedRun->id,
            'payroll_item_id' => $item1->id,
            'employee_id' => $this->emp1->id,
            'payslip_number' => 'PS-202603-0001',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-15',
            'pay_date' => '2026-03-20',
            'snapshot_payload' => [
                'employee' => ['code' => 'EMP-9001', 'name' => 'Juan Dela Cruz'],
                'currency' => 'PHP',
                'summary' => ['gross_pay' => 15000.00, 'total_deductions' => 1650.00, 'net_pay' => 13350.00],
                'earnings' => [],
                'deductions' => [],
            ],
        ]);

        Payslip::create([
            'payroll_run_id' => $this->finalizedRun->id,
            'payroll_item_id' => $item2->id,
            'employee_id' => $this->emp2->id,
            'payslip_number' => 'PS-202603-0002',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-15',
            'pay_date' => '2026-03-20',
            'snapshot_payload' => [
                'employee' => ['code' => 'EMP-9002', 'name' => 'Maria Santos'],
                'currency' => 'PHP',
                'summary' => ['gross_pay' => 12500.00, 'total_deductions' => 1300.00, 'net_pay' => 11200.00],
                'earnings' => [],
                'deductions' => [],
            ],
        ]);

        $this->draftRun = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-202603-C2-DRAFT',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 3,
            'cutoff_sequence' => 2,
            'period_start' => '2026-03-16',
            'period_end' => '2026-03-31',
            'pay_date' => '2026-04-05',
            'status' => PayrollRun::STATUS_DRAFT,
        ]);
    }

    public function test_bank_account_number_is_encrypted_at_rest_and_decrypted_on_model(): void
    {
        $rawCiphertext = DB::table('employee_compensation_profiles')
            ->where('id', $this->profile1->id)
            ->value('bank_account_number');

        $this->assertNotNull($rawCiphertext);
        $this->assertNotSame('001234567890', $rawCiphertext);
        $this->assertSame('001234567890', $this->profile1->fresh()->bank_account_number);
    }

    public function test_bank_disbursement_export_supports_generic_bdo_and_bpi_formats(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        // 1. Generic CSV
        $genericRes = $this->get("/api/payroll/runs/{$this->finalizedRun->id}/export/bank-disbursement?bank_format=generic&format=csv");
        $genericRes->assertOk();
        $genericCsv = $genericRes->streamedContent();
        $this->assertStringContainsString('Employee Code', $genericCsv);
        $this->assertStringContainsString('EMP-9001', $genericCsv);
        $this->assertStringContainsString('001234567890', $genericCsv);
        $this->assertStringContainsString('13350.00', $genericCsv);
        $this->assertStringContainsString('009876543210', $genericCsv);
        $this->assertStringContainsString('11200.00', $genericCsv);

        // 2. BDO CSV
        $bdoRes = $this->get("/api/payroll/runs/{$this->finalizedRun->id}/export/bank-disbursement?bank_format=bdo&format=csv&funding_account=9988776655");
        $bdoRes->assertOk();
        $bdoCsv = $bdoRes->streamedContent();
        $this->assertStringContainsString('Funding Account', $bdoCsv);
        $this->assertStringContainsString('9988776655', $bdoCsv);
        $this->assertStringContainsString('20260320', $bdoCsv);
        $this->assertStringContainsString('PAYROLL PR-202603-C1-TEST EMP-9001', $bdoCsv);

        // 3. BPI XLSX
        $bpiRes = $this->get("/api/payroll/runs/{$this->finalizedRun->id}/export/bank-disbursement?bank_format=bpi&format=xlsx");
        $bpiRes->assertOk();
        $xlsxBinary = $bpiRes->streamedContent();
        $this->assertNotEmpty($xlsxBinary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'bpi_test_') . '.xlsx';
        file_put_contents($tmpFile, $xlsxBinary);
        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $rows = $spreadsheet->getActiveSheet()->toArray();
            $this->assertSame('BPI Account Number', $rows[0][1]);
            $this->assertSame('001234567890', (string) $rows[1][1]);
            $this->assertEquals(13350.00, (float) $rows[1][3]);
            $this->assertSame('009876543210', (string) $rows[2][1]);
            $this->assertEquals(11200.00, (float) $rows[2][3]);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_statutory_remittance_schedule_export_aggregates_finalized_runs(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        // Multi-sheet XLSX for 'all' agencies
        $xlsxRes = $this->get('/api/payroll/reports/statutory-remittance?year=2026&month=3&agency=all&format=xlsx');
        $xlsxRes->assertOk();
        $xlsxBinary = $xlsxRes->streamedContent();
        $this->assertNotEmpty($xlsxBinary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'stat_test_') . '.xlsx';
        file_put_contents($tmpFile, $xlsxBinary);
        try {
            $spreadsheet = IOFactory::load($tmpFile);
            $sheetNames = $spreadsheet->getSheetNames();
            $this->assertSame(['Summary', 'SSS', 'PhilHealth', 'Pag-IBIG', 'Withholding Tax'], $sheetNames);

            $summaryRows = $spreadsheet->getSheetByName('Summary')->toArray();
            $this->assertSame('SSS Number', $summaryRows[0][2]);
            $this->assertSame('34-1234567-8', (string) $summaryRows[1][2]);
            $this->assertEquals(675.00, (float) $summaryRows[1][7]); // SSS EE
            $this->assertEquals(500.00, (float) $summaryRows[1][13]); // Withholding Tax

            $birRows = $spreadsheet->getSheetByName('Withholding Tax')->toArray();
            $this->assertSame('123-456-789-000', (string) $birRows[1][2]);
            $this->assertEquals(500.00, (float) $birRows[1][4]);
        } finally {
            @unlink($tmpFile);
        }

        // Single-agency CSV
        $sssCsvRes = $this->get('/api/payroll/reports/statutory-remittance?year=2026&month=3&agency=sss&format=csv');
        $sssCsvRes->assertOk();
        $sssCsv = $sssCsvRes->streamedContent();
        $this->assertStringContainsString('SSS Number', $sssCsv);
        $this->assertStringContainsString('34-1234567-8', $sssCsv);
        $this->assertStringContainsString('675.00', $sssCsv);
    }

    public function test_distribute_payslips_endpoint_and_job_record_distributed_at_and_channels(): void
    {
        Mail::fake();
        Queue::fake([SendAdminBotNotificationJob::class]);

        // Link a Telegram bot subscription for emp1's user
        $telegramSub = UserBotSubscription::create([
            'user_id' => $this->empUser->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-1001',
            'platform_chat_id' => 'chat-1001',
            'platform_username' => 'juandc',
            'status' => UserBotSubscription::STATUS_ACTIVE,
            'categories' => ['all'],
            'min_level' => 'info',
            'verified_at' => now(),
        ]);

        // Endpoint queues DistributePayrollPayslipsJob
        Queue::fake([DistributePayrollPayslipsJob::class]);
        $this->actingAs($this->admin, 'sanctum');
        $res = $this->postJson("/api/payroll/runs/{$this->finalizedRun->id}/distribute-payslips", [
            'channels' => ['email', 'telegram'],
            'password_protect' => true,
        ]);
        $res->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.password_protect', true);

        Queue::assertPushed(DistributePayrollPayslipsJob::class, function (DistributePayrollPayslipsJob $job) {
            return $job->payrollRunId === $this->finalizedRun->id
                && $job->channels === ['email', 'telegram']
                && $job->passwordProtect === true;
        });

        // Execute job directly to verify mail, bot dispatch, and distributed_at tracking
        Queue::fake([SendAdminBotNotificationJob::class]);
        $job = new DistributePayrollPayslipsJob(
            payrollRunId: $this->finalizedRun->id,
            channels: ['email', 'telegram'],
            passwordProtect: true,
            initiatedBy: $this->admin->id,
        );
        $job->handle(app(PayslipPdfService::class));

        Mail::assertSent(PayslipDistributedMail::class, 2);
        Mail::assertSent(PayslipDistributedMail::class, function (PayslipDistributedMail $mail) {
            return $mail->hasTo('juan.delacruz@camera.hub') && $mail->isPasswordProtected === true;
        });

        Queue::assertPushed(SendAdminBotNotificationJob::class, function (SendAdminBotNotificationJob $botJob) use ($telegramSub) {
            return $botJob->subscriptionId === $telegramSub->id
                && $botJob->platform === 'telegram'
                && ($botJob->payload['category'] ?? '') === 'payroll';
        });

        $payslip1 = Payslip::where('employee_id', $this->emp1->id)->firstOrFail();
        $payslip2 = Payslip::where('employee_id', $this->emp2->id)->firstOrFail();

        $this->assertNotNull($payslip1->distributed_at);
        $this->assertSame('email,telegram', $payslip1->distribution_channel);
        $this->assertNotNull($payslip2->distributed_at);
        $this->assertSame('email', $payslip2->distribution_channel);
    }

    public function test_draft_payroll_run_is_rejected_for_disbursement_and_distribution(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson("/api/payroll/runs/{$this->draftRun->id}/distribute-payslips", [
            'channels' => ['email'],
        ])->assertStatus(422);

        $this->getJson("/api/payroll/runs/{$this->draftRun->id}/export/bank-disbursement?bank_format=generic&format=csv")
            ->assertStatus(422);
    }

    public function test_tenant_isolation_and_permission_authorization(): void
    {
        // Cross-tenant HR manager must receive 403 on another org's finalized run & statutory report
        $this->actingAs($this->otherOrgAdmin, 'sanctum');

        $this->postJson("/api/payroll/runs/{$this->finalizedRun->id}/distribute-payslips", [
            'channels' => ['email'],
        ])->assertStatus(403);

        $this->getJson("/api/payroll/runs/{$this->finalizedRun->id}/export/bank-disbursement?bank_format=generic&format=csv")
            ->assertStatus(403);

        $this->getJson("/api/payroll/reports/statutory-remittance?year=2026&month=3&organization_id={$this->org->id}")
            ->assertStatus(403);

        // Regular employee without payroll permissions must receive 403
        $this->actingAs($this->empUser, 'sanctum');

        $this->postJson("/api/payroll/runs/{$this->finalizedRun->id}/distribute-payslips", [
            'channels' => ['email'],
        ])->assertStatus(403);

        $this->getJson("/api/payroll/runs/{$this->finalizedRun->id}/export/bank-disbursement?bank_format=generic&format=csv")
            ->assertStatus(403);

        $this->getJson('/api/payroll/reports/statutory-remittance?year=2026&month=3')
            ->assertStatus(403);
    }
}
