<?php

namespace Tests\Feature;

use App\Jobs\ComputePayrollRunJob;
use App\Models\AccessLog;
use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Models\EmployeePayComponent;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\OvertimeRequest;
use App\Models\PayComponent;
use App\Models\PayrollAdjustment;
use App\Models\PayrollGroup;
use App\Models\PayrollItem;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Personnel;
use App\Models\RegularizationRequest;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessingService;
use App\Services\PayrollComputationService;
use Carbon\Carbon;
use Database\Seeders\PayrollStatutorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PayrollEngineR2Test extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private User $hrUser;
    private User $empUser1;
    private User $empUser2;
    private Employee $emp1;
    private Employee $emp2;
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
        $this->empUser1 = User::where('email', 'employee@camera.hub')->firstOrFail();

        $this->empUser2 = User::create([
            'name' => 'Jane Second',
            'email' => 'jane.second@camera.hub',
            'password' => 'password',
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $this->empUser2->assignRole('employee');

        $this->dayShift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Standard Day Shift',
            'code' => 'DAY-09-18',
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
            'pairing_mode' => 'first_in_last_out',
            'paid_break' => false,
            'break_deduction_after_hours' => 5.0,
            'overtime_threshold_minutes' => 30,
            'overtime_eligible' => true,
            'night_diff_eligible' => true,
        ]);

        $this->emp1 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->empUser1->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-0104',
            'first_name' => 'John',
            'last_name' => 'Employee',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
            'date_of_joining' => '2025-01-01',
        ]);

        $this->emp2 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->empUser2->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-0105',
            'first_name' => 'Jane',
            'last_name' => 'Second',
            'employment_type' => 'full_time',
            'employment_status' => 'probation',
            'date_of_joining' => '2025-01-01',
        ]);

        $this->policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Default Bi-Monthly Policy',
            'cycle_type' => 'bi-monthly',
            'cutoff_1_end_day' => 15,
            'cutoff_2_end_day' => 31,
            'working_days_per_year' => 261,
            'rate_divisor_mode' => 'working_days_per_year',
            'high_absence_fallback_threshold' => 0.50,
            'standard_hours_per_day' => 8.00,
            'night_diff_start' => '22:00:00',
            'night_diff_end' => '06:00:00',
            'night_diff_rate' => 0.1000,
            'min_net_pay_floor' => 0.00,
            'tax_regime' => 'PH_TRAIN_2023',
            'incomplete_punch_policy' => 'block_run',
            'overtime_approval_mode' => 'pre_approved_only',
            'rest_day_is_paid_if_unworked' => false,
            'special_non_working_paid_unworked' => false,
            'ot_multipliers' => PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
            'effective_from' => '2025-01-01',
            'is_default' => true,
        ]);
    }

    public function test_worked_end_to_end_payroll_math_statutory_and_train_tax_matches_spec(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 26100.00,
            'currency' => 'PHP',
            'tax_status' => 'standard',
            'statutory_profile' => ['sss' => true, 'philhealth' => true, 'pagibig' => true],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $rice = PayComponent::create([
            'organization_id' => $this->org->id,
            'code' => 'RICE_ALLOW',
            'name' => 'Rice Allowance',
            'category' => 'earning_allowance',
            'calculation_type' => 'fixed',
            'default_amount' => 2000.00,
            'is_taxable' => false,
            'bimonthly_split_rule' => 'split_50_50',
            'is_active' => true,
        ]);

        EmployeePayComponent::create([
            'employee_id' => $this->emp1->id,
            'pay_component_id' => $rice->id,
            'amount_or_rate' => 2000.00,
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        Holiday::create([
            'organization_id' => $this->org->id,
            'name' => 'EDSA Revolution',
            'date' => '2026-02-25',
            'type' => 'public',
            'payroll_type' => 'regular_holiday',
            'is_paid_if_unworked' => true,
            'is_recurring' => false,
        ]);

        // Seed Feb 16..28, 2026 attendance: 9 regular Mon-Fri present, 1 regular_holiday worked 10h (2h OT, 2h ND), 30m late on Feb 18, 3 rest days
        foreach (['2026-02-16', '2026-02-17', '2026-02-18', '2026-02-19', '2026-02-20', '2026-02-23', '2026-02-24', '2026-02-26', '2026-02-27'] as $d) {
            AttendanceRecord::create([
                'employee_id' => $this->emp1->id,
                'date' => $d,
                'shift_id' => $this->dayShift->id,
                'status' => $d === '2026-02-18' ? 'late' : 'present',
                'is_late' => $d === '2026-02-18',
                'late_minutes' => $d === '2026-02-18' ? 30 : 0,
                'total_work_hours' => 8.00,
                'worked_minutes' => 480,
                'work_day_type' => 'regular',
            ]);
        }

        foreach (['2026-02-21', '2026-02-22', '2026-02-28'] as $rd) {
            AttendanceRecord::create([
                'employee_id' => $this->emp1->id,
                'date' => $rd,
                'shift_id' => $this->dayShift->id,
                'status' => 'rest_day',
                'work_day_type' => 'rest_day',
            ]);
        }

        OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-02-25',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 120,
            'approved_minutes' => 120,
            'reason' => 'Holiday coverage',
            'status' => 'approved',
        ]);

        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-02-25',
            'shift_id' => $this->dayShift->id,
            'status' => 'present',
            'total_work_hours' => 10.00,
            'overtime_hours' => 2.00,
            'worked_minutes' => 600,
            'overtime_minutes' => 120,
            'approved_overtime_minutes' => 120,
            'night_diff_minutes' => 120,
            'work_day_type' => 'regular_holiday',
        ]);

        $createRes = $this->actingAs($this->hrUser, 'sanctum')
            ->postJson('/api/payroll/runs', [
                'period_year' => 2026,
                'period_month' => 2,
                'cycle_type' => 'bi-monthly',
                'cutoff_sequence' => 2,
            ])->assertStatus(201);

        $runId = $createRes->json('data.id');
        $this->assertSame('2026-02-16', $createRes->json('data.period_start'));
        $this->assertSame('2026-02-28', $createRes->json('data.period_end'));

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/compute")
            ->assertStatus(202);

        $item = PayrollItem::where('payroll_run_id', $runId)
            ->where('employee_id', $this->emp1->id)
            ->firstOrFail();

        $this->assertEquals(1200.0000, $item->daily_rate);
        $this->assertEquals(150.0000, $item->hourly_rate);
        $this->assertEquals(13050.00, $item->basic_pay);
        $this->assertEquals(75.00, $item->late_deduction);
        $this->assertEquals(1200.00, $item->holiday_rest_pay);
        $this->assertEquals(780.00, $item->overtime_pay);
        $this->assertEquals(60.00, $item->night_diff_pay);
        $this->assertEquals(1000.00, $item->allowances_total);
        $this->assertEquals(16090.00, $item->gross_pay);
        $this->assertEquals(1011.25, $item->statutory_deductions);
        $this->assertEquals(538.01, $item->tax_deduction);
        $this->assertEquals(1624.26, $item->total_deductions);
        $this->assertEquals(14465.74, $item->net_pay);
    }

    public function test_mid_period_hire_proration_and_high_absence_distortion_guard(): void
    {
        // Employee 1 joins mid-period on Feb 9 (7 active calendar days out of 15 in Feb 1..15)
        $this->emp1->update(['date_of_joining' => '2026-02-09']);
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 30000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2026-02-01',
            'is_active' => true,
        ]);

        // Employee 2 misses 9 of 10 scheduled Mon-Fri days in Feb 1..15 (present only on Feb 13)
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp2->id,
            'pay_basis' => 'monthly',
            'base_rate' => 26100.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        AttendanceRecord::create([
            'employee_id' => $this->emp2->id,
            'date' => '2026-02-13',
            'shift_id' => $this->dayShift->id,
            'status' => 'present',
            'total_work_hours' => 8.00,
            'worked_minutes' => 480,
            'work_day_type' => 'regular',
        ]);

        // Mark emp1 present Feb 9..13
        foreach (['2026-02-09', '2026-02-10', '2026-02-11', '2026-02-12', '2026-02-13'] as $d) {
            AttendanceRecord::create([
                'employee_id' => $this->emp1->id,
                'date' => $d,
                'shift_id' => $this->dayShift->id,
                'status' => 'present',
                'total_work_hours' => 8.00,
                'worked_minutes' => 480,
                'work_day_type' => 'regular',
            ]);
        }

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-PRORATE-1',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 2,
            'cutoff_sequence' => 1,
            'period_start' => '2026-02-01',
            'period_end' => '2026-02-15',
            'status' => 'DRAFT',
        ]);

        app(PayrollComputationService::class)->computeRun($run);

        $item1 = PayrollItem::where('payroll_run_id', $run->id)->where('employee_id', $this->emp1->id)->firstOrFail();
        // Full cutoff = 15000, active = 7/15 => 7000.00; 0 absent_days before joining
        $this->assertEquals(7000.00, $item1->basic_pay);
        $this->assertEquals(0.0, $item1->absent_days);
        $this->assertEquals(7000.00, $item1->net_pay);

        $item2 = PayrollItem::where('payroll_run_id', $run->id)->where('employee_id', $this->emp2->id)->firstOrFail();
        // High absence guard (>50% absent on 261d): 1 worked day * daily_rate 1200 = 1200.00 net basic pay
        $this->assertEquals(13050.00, $item2->basic_pay);
        $this->assertEquals(11850.00, $item2->absence_deduction);
        $this->assertEquals(1200.00, $item2->net_pay);
    }

    public function test_odd_centavo_split_and_net_pay_floor_deferral_with_loan_balance(): void
    {
        $this->policy->update(['min_net_pay_floor' => 1000.00]);

        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'daily',
            'base_rate' => 800.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $allow = PayComponent::create([
            'organization_id' => $this->org->id,
            'code' => 'ODD_ALLOW',
            'name' => 'Odd Centavo Allowance',
            'category' => 'earning_allowance',
            'calculation_type' => 'fixed',
            'default_amount' => 525.25,
            'is_taxable' => false,
            'bimonthly_split_rule' => 'split_50_50',
            'is_active' => true,
        ]);

        $loan = PayComponent::create([
            'organization_id' => $this->org->id,
            'code' => 'COOP_LOAN',
            'name' => 'Coop Loan',
            'category' => 'deduction_loan',
            'calculation_type' => 'fixed',
            'default_amount' => 2000.00,
            'is_taxable' => false,
            'bimonthly_split_rule' => 'full_each_cutoff',
            'is_active' => true,
        ]);

        EmployeePayComponent::create([
            'employee_id' => $this->emp1->id,
            'pay_component_id' => $allow->id,
            'amount_or_rate' => 525.25,
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $loanAssignment = EmployeePayComponent::create([
            'employee_id' => $this->emp1->id,
            'pay_component_id' => $loan->id,
            'amount_or_rate' => 2000.00,
            'remaining_balance' => 5000.00,
            'priority' => 10,
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        // 2 worked days -> 1600 basic
        foreach (['2026-03-02', '2026-03-03'] as $d) {
            AttendanceRecord::create([
                'employee_id' => $this->emp1->id,
                'date' => $d,
                'shift_id' => $this->dayShift->id,
                'status' => 'present',
                'total_work_hours' => 8.0,
                'worked_minutes' => 480,
                'work_day_type' => 'regular',
            ]);
        }

        // Cutoff 1: 525.25 -> 262.63; gross = 1862.63; floor = 1000.00 => max collectible loan = 862.63, arrears = 1137.37
        $run1 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-SPLIT-C1',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 3,
            'cutoff_sequence' => 1,
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-15',
            'status' => 'DRAFT',
        ]);

        $service = app(PayrollComputationService::class);
        $service->computeRun($run1);
        $item1 = PayrollItem::where('payroll_run_id', $run1->id)->firstOrFail();

        $this->assertEquals(262.63, $item1->allowances_total);
        $this->assertEquals(1862.63, $item1->gross_pay);
        $this->assertEquals(862.63, $item1->other_deductions);
        $this->assertEquals(1000.00, $item1->net_pay);
        $this->assertEquals(1137.37, $item1->arrears_carried_over);

        // Finalize -> loan remaining_balance decrements by 862.63 (5000 - 862.63 = 4137.37)
        $run1->update(['status' => 'APPROVED']);
        $service->finalizeRun($run1, $this->admin);
        $this->assertEquals(4137.37, (float) $loanAssignment->fresh()->remaining_balance);

        // Void -> loan remaining_balance restores to 5000.00
        $service->voidRun($run1->fresh(), $this->admin, 'Correcting March loan deduction schedule');
        $this->assertEquals(5000.00, (float) $loanAssignment->fresh()->remaining_balance);

        // Cutoff 2: 525.25 -> 262.62 (odd centavo reconciliation: 262.63 + 262.62 = 525.25)
        $run2 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-SPLIT-C2',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 3,
            'cutoff_sequence' => 2,
            'period_start' => '2026-03-16',
            'period_end' => '2026-03-31',
            'status' => 'DRAFT',
        ]);
        $service->computeRun($run2);
        $item2 = PayrollItem::where('payroll_run_id', $run2->id)->firstOrFail();
        $this->assertEquals(262.62, $item2->allowances_total);
    }

    public function test_rbac_separation_of_duties_overlap_cas_incomplete_blocking_and_period_locks(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 24000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        // Incomplete punch blocks finalization under block_run
        $incompleteRec = AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-04-10',
            'shift_id' => $this->dayShift->id,
            'status' => 'incomplete',
            'is_anomaly' => true,
            'anomaly_type' => 'MISSING_OUT',
            'work_day_type' => 'regular',
        ]);

        $createRes = $this->actingAs($this->hrUser, 'sanctum')
            ->postJson('/api/payroll/runs', [
                'period_year' => 2026,
                'period_month' => 4,
                'cycle_type' => 'bi-monthly',
                'cutoff_sequence' => 1,
            ])->assertStatus(201);

        $runId = $createRes->json('data.id');

        // Overlap rejection -> 422
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson('/api/payroll/runs', [
                'period_year' => 2026,
                'period_month' => 4,
                'cycle_type' => 'bi-monthly',
                'cutoff_sequence' => 1,
            ])->assertStatus(422);

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/compute")
            ->assertStatus(202);

        $run = PayrollRun::findOrFail($runId);
        $this->assertSame('COMPUTED', $run->status);
        $this->assertSame(1, $run->blocking_anomalies_count);

        // CAS lock check: if Redis lock is held, ComputePayrollRunJob exits without re-running
        $lock = Cache::lock("payroll_run:{$runId}", 300);
        $this->assertTrue($lock->get());
        (new ComputePayrollRunJob($runId))->handle(app(PayrollComputationService::class));
        $lock->release();

        // HR marks reviewed
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/review")
            ->assertOk()
            ->assertJsonPath('data.status', 'REVIEWED');

        // Separation of duties: hr-manager CANNOT approve -> 403
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/approve")
            ->assertStatus(403);

        // Admin approves
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'APPROVED');

        // Finalize blocked because blocking_anomalies_count === 1 -> 422
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/finalize")
            ->assertStatus(422);

        // Resolve anomaly, reopen, recompute, re-review, re-approve, finalize
        $incompleteRec->update([
            'status' => 'present',
            'total_work_hours' => 8.0,
            'worked_minutes' => 480,
            'is_anomaly' => false,
            'anomaly_type' => null,
        ]);

        $this->actingAs($this->hrUser, 'sanctum')->postJson("/api/payroll/runs/{$runId}/reopen")->assertOk();
        $this->actingAs($this->hrUser, 'sanctum')->postJson("/api/payroll/runs/{$runId}/compute")->assertStatus(202);
        $this->actingAs($this->hrUser, 'sanctum')->postJson("/api/payroll/runs/{$runId}/review")->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/payroll/runs/{$runId}/approve")->assertOk();

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/finalize")
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'FINALIZED');

        // AttendanceRecord is now locked
        $this->assertSame($runId, $incompleteRec->fresh()->locked_by_payroll_run_id);

        // Payslip issued + ownership checks
        $payslip = Payslip::where('payroll_run_id', $runId)->where('employee_id', $this->emp1->id)->firstOrFail();
        $this->actingAs($this->empUser1, 'sanctum')->getJson("/api/payslips/{$payslip->id}")->assertOk();
        $this->actingAs($this->empUser2, 'sanctum')->getJson("/api/payslips/{$payslip->id}")->assertStatus(403);
        $this->actingAs($this->empUser1, 'sanctum')->get("/api/payslips/{$payslip->id}/download")->assertOk();

        // XLSX export
        $xlsxRes = $this->actingAs($this->hrUser, 'sanctum')
            ->get("/api/payroll/runs/{$runId}/export?format=xlsx");
        $xlsxRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('Content-Type')
        );

        // PeriodLockedException (HTTP 422) on override, manual punch, regularization approve, OT approve, and leave approve
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/attendance/{$incompleteRec->id}/override", [
                'status' => 'absent',
                'remarks' => 'Post-finalization edit',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/attendance/manual-entry', [
                'employee_id' => $this->emp1->id,
                'punch_time' => '2026-04-10 09:00:00',
                'direction' => 'in',
                'reason' => 'Manual entry on locked period',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        $reg = RegularizationRequest::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-04-11',
            'requested_in' => '2026-04-11 09:00:00',
            'requested_out' => '2026-04-11 18:00:00',
            'reason' => 'Forgot punch',
            'status' => 'pending',
        ]);
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/regularization-requests/{$reg->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        $leaveType = LeaveType::create([
            'organization_id' => $this->org->id,
            'name' => 'Annual Leave',
            'code' => 'AL-LOCK',
            'max_days_per_year' => 15,
            'is_paid' => true,
        ]);
        LeaveBalance::create([
            'employee_id' => $this->emp1->id,
            'leave_type_id' => $leaveType->id,
            'year' => 2026,
            'allocated' => 15,
            'used' => 0,
            'pending' => 1,
        ]);
        $lr = LeaveRequest::create([
            'employee_id' => $this->emp1->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => '2026-04-13',
            'end_date' => '2026-04-13',
            'total_days' => 1.0,
            'reason' => 'Leave on locked period',
            'status' => 'pending',
        ]);
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/leave-requests/{$lr->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        $ot = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-04-12',
            'requested_minutes' => 120,
            'reason' => 'OT on locked date',
            'status' => 'pending',
        ]);
        // Self-approval blocked 403
        $this->actingAs($this->empUser1, 'sanctum')
            ->putJson("/api/overtime-requests/{$ot->id}/approve")
            ->assertStatus(403);
        // Admin approval on locked date blocked 422
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/overtime-requests/{$ot->id}/approve")
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        // Late camera_auto telemetry punch on locked date creates PayrollAdjustment note without mutating AttendanceRecord
        $punchResult = app(AttendanceProcessingService::class)->processPunch(
            employee: $this->emp1,
            punchTime: Carbon::parse('2026-04-10 18:05:00', 'Asia/Manila'),
            direction: 'out',
            source: 'camera_auto'
        );
        $this->assertNull($punchResult);
        $this->assertDatabaseHas('payroll_adjustments', [
            'employee_id' => $this->emp1->id,
            'source_payroll_run_id' => $runId,
            'code' => 'LATE_TELEMETRY_PUNCH',
            'status' => 'pending',
        ]);

        // Void run unlocks attendance_records
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$runId}/void", [
                'void_reason' => 'Re-opening April cutoff for missed telemetry adjustments',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'VOIDED');

        $this->assertNull($incompleteRec->fresh()->locked_by_payroll_run_id);
    }

    public function test_backfill_command_is_idempotent_and_overnight_shift_attribution_works(): void
    {
        $overnightShift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Night Shift',
            'code' => 'NIGHT-22-07',
            'shift_start' => '22:00:00',
            'shift_end' => '07:00:00',
            'grace_period_minutes' => 15,
            'early_out_threshold_minutes' => 15,
            'half_day_threshold_hours' => 4.0,
            'min_hours_full_day' => 8.0,
            'is_overnight' => true,
            'break_duration_minutes' => 60,
            'is_flexible' => false,
            'is_active' => true,
        ]);
        $this->emp1->update(['shift_id' => $overnightShift->id]);

        $personnel = Personnel::create([
            'customize_id' => 1040,
            'name' => 'John Employee',
            'person_type' => 0,
        ]);
        $this->emp1->update(['personnel_id' => $personnel->id]);

        $device = Device::create([
            'device_id' => 'CAM-GATE-01',
            'name' => 'Main Gate',
            'ip_address' => '192.168.1.50',
            'organization_id' => $this->org->id,
            'device_role' => 'bidirectional',
            'is_active' => true,
        ]);

        // Overnight 2026-02-15 22:00 -> 2026-02-16 07:05 (both should attribute to work_date = 2026-02-15)
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => 1040,
            'person_name' => 'John Employee',
            'verify_status' => 1,
            'verify_type' => 1,
            'person_type' => 0,
            'similarity' => 92.5,
            'captured_at' => Carbon::parse('2026-02-15 22:00:00', 'Asia/Manila'),
        ]);
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => 1040,
            'person_name' => 'John Employee',
            'verify_status' => 1,
            'verify_type' => 1,
            'person_type' => 0,
            'similarity' => 91.0,
            'captured_at' => Carbon::parse('2026-02-16 07:05:00', 'Asia/Manila'),
        ]);

        // Run backfill twice to verify idempotency
        $this->artisan('attendance:backfill', [
            '--from' => '2026-02-15',
            '--to' => '2026-02-16',
            '--organization_id' => $this->org->id,
        ])->assertExitCode(0);

        $this->artisan('attendance:backfill', [
            '--from' => '2026-02-15',
            '--to' => '2026-02-16',
            '--organization_id' => $this->org->id,
        ])->assertExitCode(0);

        $this->assertSame(2, AttendancePunch::where('employee_id', $this->emp1->id)->count());

        $rec = AttendanceRecord::where('employee_id', $this->emp1->id)
            ->whereDate('date', '2026-02-15')
            ->firstOrFail();

        $this->assertSame('present', $rec->status);
        $this->assertEquals(8.08, $rec->total_work_hours); // 9h05m - 60m break = 8h05m = 8.08h
        $this->assertFalse($rec->is_early_out);
        $this->assertGreaterThanOrEqual(420, $rec->night_diff_minutes);
    }

    public function test_multi_run_same_month_finalization_generates_unique_payslip_numbers(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 24000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        $service = app(PayrollComputationService::class);

        $run1 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-202605-C1',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 5,
            'cutoff_sequence' => 1,
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-15',
            'status' => 'DRAFT',
        ]);
        $service->computeRun($run1);
        $run1->update(['status' => 'APPROVED']);
        $service->finalizeRun($run1->fresh(), $this->admin);

        $run2 = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-202605-C2',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 5,
            'cutoff_sequence' => 2,
            'period_start' => '2026-05-16',
            'period_end' => '2026-05-31',
            'status' => 'DRAFT',
        ]);
        $service->computeRun($run2);
        $run2->update(['status' => 'APPROVED']);
        $service->finalizeRun($run2->fresh(), $this->admin);

        $ps1 = Payslip::where('payroll_run_id', $run1->id)->where('employee_id', $this->emp1->id)->firstOrFail();
        $ps2 = Payslip::where('payroll_run_id', $run2->id)->where('employee_id', $this->emp1->id)->firstOrFail();

        $this->assertNotSame($ps1->payslip_number, $ps2->payslip_number);
        $this->assertStringStartsWith('PS-202605-', $ps1->payslip_number);
        $this->assertStringStartsWith('PS-202605-', $ps2->payslip_number);
    }

    public function test_daily_worked_regular_holiday_pays_2x_and_single_counts_payable_days(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'daily',
            'base_rate' => 1000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        Holiday::create([
            'organization_id' => $this->org->id,
            'name' => 'Labor Day',
            'date' => '2026-05-01',
            'type' => 'public',
            'payroll_type' => 'regular_holiday',
            'is_paid_if_unworked' => true,
            'is_recurring' => false,
        ]);

        // Worked 8 hours on regular_holiday (Friday)
        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-05-01',
            'shift_id' => $this->dayShift->id,
            'status' => 'present',
            'total_work_hours' => 8.00,
            'worked_minutes' => 480,
            'work_day_type' => 'regular_holiday',
        ]);

        // Unworked regular_holiday or rest days: make May 4 regular day present to verify both
        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-05-04',
            'shift_id' => $this->dayShift->id,
            'status' => 'present',
            'total_work_hours' => 8.00,
            'worked_minutes' => 480,
            'work_day_type' => 'regular',
        ]);

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-DAILY-HOL',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 5,
            'cutoff_sequence' => 1,
            'period_start' => '2026-05-01',
            'period_end' => '2026-05-15',
            'status' => 'DRAFT',
        ]);

        app(PayrollComputationService::class)->computeRun($run);

        $item = PayrollItem::where('payroll_run_id', $run->id)
            ->where('employee_id', $this->emp1->id)
            ->firstOrFail();

        // 1 regular day = 1000.00 in basic_pay; 1 worked regular holiday = 2000.00 in holiday_rest_pay; total = 3000.00 (NOT 4000.00)
        $this->assertEquals(1000.00, $item->basic_pay);
        $this->assertEquals(2000.00, $item->holiday_rest_pay);
        $this->assertEquals(3000.00, $item->gross_pay);
        $this->assertEquals(2.0, $item->payable_days);
    }

    public function test_payroll_run_items_anomalies_only_filter_works_across_drivers(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 24000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp2->id,
            'pay_basis' => 'monthly',
            'base_rate' => 24000.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-06-05',
            'shift_id' => $this->dayShift->id,
            'status' => 'incomplete',
            'is_anomaly' => true,
            'anomaly_type' => 'MISSING_OUT',
            'work_day_type' => 'regular',
        ]);
        AttendanceRecord::create([
            'employee_id' => $this->emp2->id,
            'date' => '2026-06-05',
            'shift_id' => $this->dayShift->id,
            'status' => 'present',
            'total_work_hours' => 8.0,
            'worked_minutes' => 480,
            'is_anomaly' => false,
            'work_day_type' => 'regular',
        ]);

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-ANOM-FILTER',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 6,
            'cutoff_sequence' => 1,
            'period_start' => '2026-06-01',
            'period_end' => '2026-06-15',
            'status' => 'DRAFT',
        ]);

        app(PayrollComputationService::class)->computeRun($run);

        $res = $this->actingAs($this->hrUser, 'sanctum')
            ->getJson("/api/payroll/runs/{$run->id}/items?anomalies_only=1")
            ->assertOk();

        $empIds = collect($res->json('data'))->pluck('employee_id')->all();
        $this->assertSame([$this->emp1->id], $empIds);
    }

    public function test_manager_and_receptionist_have_payslips_view_own_and_zero_subordinate_ot_scoping(): void
    {
        $manager = User::where('email', 'manager@camera.hub')->firstOrFail();
        $receptionist = User::where('email', 'reception@camera.hub')->firstOrFail();

        $this->assertTrue($manager->hasPermission('payslips.view_own'));
        $this->assertTrue($receptionist->hasPermission('payslips.view_own'));

        $mgrEmp = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $manager->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-MGR-01',
            'first_name' => 'Manager',
            'last_name' => 'ZeroSubs',
            'employment_status' => 'active',
        ]);

        // Manager's own OT request vs another employee's OT request (with 0 subordinates)
        $ownOt = OvertimeRequest::create([
            'employee_id' => $mgrEmp->id,
            'work_date' => '2026-06-10',
            'requested_minutes' => 60,
            'reason' => 'Own OT',
            'status' => 'pending',
        ]);
        $otherOt = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-06-10',
            'requested_minutes' => 90,
            'reason' => 'Other emp OT',
            'status' => 'pending',
        ]);

        $res = $this->actingAs($manager, 'sanctum')
            ->getJson('/api/overtime-requests')
            ->assertOk();

        $returnedIds = collect($res->json('data'))->pluck('id')->all();
        $this->assertContains($ownOt->id, $returnedIds);
        $this->assertNotContains($otherOt->id, $returnedIds);
    }

    public function test_regularization_non_utc_org_timezone_and_attendance_override_minute_sync(): void
    {
        $nyOrg = Organization::create([
            'name' => 'New York Branch',
            'code' => 'NY-BR',
            'timezone' => 'America/New_York',
            'is_active' => true,
        ]);
        $nyUser = User::factory()->create([
            'organization_id' => $nyOrg->id,
            'is_active' => true,
        ]);
        $nyUser->assignRole('employee');
        $nyEmp = Employee::create([
            'organization_id' => $nyOrg->id,
            'user_id' => $nyUser->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'NY-001',
            'first_name' => 'Alice',
            'last_name' => 'York',
            'employment_status' => 'active',
        ]);

        $regRes = $this->actingAs($nyUser, 'sanctum')
            ->postJson('/api/regularization-requests', [
                'employee_id' => $nyEmp->id,
                'date' => '2026-06-08',
                'requested_in' => '2026-06-08 09:00:00',
                'requested_out' => '2026-06-08 18:00:00',
                'reason' => 'Forgot badge in NY office',
            ])
            ->assertStatus(201);

        $reg = RegularizationRequest::findOrFail($regRes->json('data.id'));
        $appTz = config('app.timezone', 'Asia/Manila');
        $expectedInAppTz = Carbon::parse('2026-06-08 09:00:00', 'America/New_York')->setTimezone($appTz);
        $this->assertSame(
            $expectedInAppTz->format('Y-m-d H:i:s'),
            Carbon::parse($reg->requested_in)->setTimezone($appTz)->format('Y-m-d H:i:s')
        );

        // AttendanceController::override syncs worked_minutes, overtime_minutes, approved_overtime_minutes
        $rec = AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-06-09',
            'shift_id' => $this->dayShift->id,
            'status' => 'incomplete',
            'total_work_hours' => 0.0,
            'overtime_hours' => 0.0,
            'worked_minutes' => 0,
            'overtime_minutes' => 0,
            'approved_overtime_minutes' => 0,
            'is_anomaly' => true,
            'anomaly_type' => 'MISSING_OUT',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/attendance/{$rec->id}/override", [
                'status' => 'present',
                'total_work_hours' => 9.5,
                'overtime_hours' => 1.5,
                'remarks' => 'Verified shift and OT via CCTV',
            ])
            ->assertOk();

        $rec->refresh();
        $this->assertSame(570, (int) $rec->worked_minutes);
        $this->assertSame(90, (int) $rec->overtime_minutes);
        $this->assertSame(90, (int) $rec->approved_overtime_minutes);
        $this->assertFalse((bool) $rec->is_anomaly);
    }

    public function test_half_day_leave_and_post_compute_adjustment_and_calculating_void_guard(): void
    {
        EmployeeCompensationProfile::create([
            'employee_id' => $this->emp1->id,
            'pay_basis' => 'monthly',
            'base_rate' => 26100.00,
            'tax_status' => 'exempt',
            'statutory_profile' => ['sss' => false, 'philhealth' => false, 'pagibig' => false],
            'effective_from' => '2025-01-01',
            'is_active' => true,
        ]);

        // Half-day without leave and 240 undertime_minutes must NOT double-deduct both 0.5*dailyRate and 240*minuteRate
        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'date' => '2026-07-01',
            'shift_id' => $this->dayShift->id,
            'status' => 'half_day',
            'total_work_hours' => 4.0,
            'worked_minutes' => 240,
            'undertime_minutes' => 240,
            'work_day_type' => 'regular',
        ]);
        foreach (['2026-07-02', '2026-07-03', '2026-07-06', '2026-07-07', '2026-07-08', '2026-07-09', '2026-07-10', '2026-07-13', '2026-07-14', '2026-07-15'] as $d) {
            AttendanceRecord::create([
                'employee_id' => $this->emp1->id,
                'date' => $d,
                'shift_id' => $this->dayShift->id,
                'status' => 'present',
                'total_work_hours' => 8.0,
                'worked_minutes' => 480,
                'work_day_type' => 'regular',
            ]);
        }

        $service = app(PayrollComputationService::class);
        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-HD-NODBL',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 7,
            'cutoff_sequence' => 1,
            'period_start' => '2026-07-01',
            'period_end' => '2026-07-15',
            'status' => 'DRAFT',
        ]);

        $service->computeRun($run);
        $item = PayrollItem::where('payroll_run_id', $run->id)->firstOrFail();

        // daily_rate = 1200 => 0.5 * 1200 = 600.00 absence_deduction, 0.00 undertime_deduction
        $this->assertEquals(600.00, $item->absence_deduction);
        $this->assertEquals(0.00, $item->undertime_deduction);

        // Post-compute adjustment created AFTER computeRun must NOT be swallowed on finalizeRun
        $postAdj = PayrollAdjustment::create([
            'organization_id' => $this->org->id,
            'employee_id' => $this->emp1->id,
            'adjustment_type' => 'earning',
            'code' => 'POST_COMPUTE_BONUS',
            'description' => 'Created after computeRun',
            'amount' => 500.00,
            'is_taxable' => true,
            'status' => 'pending',
        ]);

        $run->update(['status' => PayrollRun::STATUS_APPROVED]);
        $service->finalizeRun($run->fresh(), $this->admin);
        $this->assertSame('pending', $postAdj->fresh()->status);
        $this->assertNull($postAdj->fresh()->target_payroll_run_id);

        // voidRun() rejects CALCULATING with HTTP 422
        $calcRun = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-CALC-LOCK',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 8,
            'cutoff_sequence' => 1,
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-15',
            'status' => PayrollRun::STATUS_CALCULATING,
        ]);

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/payroll/runs/{$calcRun->id}/void", [
                'void_reason' => 'Attempt void while calculating',
            ])
            ->assertStatus(422);
    }
}
