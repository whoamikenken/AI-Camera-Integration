<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OvertimeRequest;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessingService;
use Carbon\Carbon;
use Database\Seeders\PayrollStatutorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OvertimeRequestCancellationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private User $hrUser;
    private User $empUser1;
    private User $empUser2;
    private Employee $emp1;
    private Employee $emp2;
    private Shift $dayShift;
    private PayrollPolicy $policy;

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
            'name' => 'Jane Colleague',
            'email' => 'jane.colleague@camera.hub',
            'password' => 'password',
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $this->empUser2->assignRole('employee');

        $this->dayShift = Shift::create([
            'organization_id' => $this->org->id,
            'name' => 'Standard Day Shift',
            'code' => 'OT-CANCEL-DAY',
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

        $this->policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Pre-Approved OT Policy',
            'cycle_type' => 'bi-monthly',
            'cutoff_1_end_day' => 15,
            'cutoff_2_end_day' => 31,
            'standard_work_days_per_month' => 22,
            'standard_work_hours_per_day' => 8.0,
            'overtime_approval_mode' => 'pre_approved_only',
            'is_default' => true,
        ]);

        $this->emp1 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->empUser1->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-OT-01',
            'first_name' => 'John',
            'last_name' => 'Worker',
            'employment_status' => 'active',
        ]);

        $this->emp2 = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->empUser2->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-OT-02',
            'first_name' => 'Jane',
            'last_name' => 'Colleague',
            'employment_status' => 'active',
        ]);
    }

    public function test_employee_can_cancel_own_pending_overtime_via_post_and_put(): void
    {
        $otPost = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-10',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 120,
            'reason' => 'Server patching',
            'status' => 'pending',
        ]);

        $this->actingAs($this->empUser1, 'sanctum')
            ->postJson("/api/overtime-requests/{$otPost->id}/cancel", [
                'cancellation_reason' => 'Task finished during regular shift',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', $this->empUser1->id)
            ->assertJsonPath('data.cancellation_reason', 'Task finished during regular shift');

        $otPost->refresh();
        $this->assertSame('cancelled', $otPost->status);
        $this->assertSame($this->empUser1->id, $otPost->cancelled_by);
        $this->assertNotNull($otPost->cancelled_at);
        $this->assertSame('Task finished during regular shift', $otPost->cancellation_reason);

        // Also verify PUT verb with default reason fallback
        $otPut = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-11',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Inventory check',
            'status' => 'pending',
        ]);

        $this->actingAs($this->empUser1, 'sanctum')
            ->putJson("/api/overtime-requests/{$otPut->id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Cancelled by user');
    }

    public function test_employee_cannot_cancel_own_approved_or_other_employees_overtime(): void
    {
        $approvedOwn = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-12',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 90,
            'approved_minutes' => 90,
            'reason' => 'Deployment support',
            'status' => 'approved',
            'approved_by' => $this->hrUser->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($this->empUser1, 'sanctum')
            ->postJson("/api/overtime-requests/{$approvedOwn->id}/cancel", [
                'cancellation_reason' => 'No longer needed',
            ])
            ->assertStatus(403);

        $this->assertSame('approved', $approvedOwn->fresh()->status);

        $otherPending = OvertimeRequest::create([
            'employee_id' => $this->emp2->id,
            'work_date' => '2026-07-12',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Other employee OT',
            'status' => 'pending',
        ]);

        $this->actingAs($this->empUser1, 'sanctum')
            ->postJson("/api/overtime-requests/{$otherPending->id}/cancel")
            ->assertStatus(403);

        $this->assertSame('pending', $otherPending->fresh()->status);
    }

    public function test_hr_cancelling_approved_overtime_recalculates_daily_attendance(): void
    {
        $workDate = '2026-07-15';

        // Create 10h worked day (09:00 - 20:00 with 1h break => 9h regular/worked = 120m OT beyond 8h)
        AttendancePunch::create([
            'employee_id' => $this->emp1->id,
            'punch_time' => Carbon::parse("{$workDate} 09:00:00", $this->org->timezone ?? 'Asia/Manila')->utc(),
            'direction' => 'in',
            'source' => 'manual',
            'status' => 'valid',
        ]);
        AttendancePunch::create([
            'employee_id' => $this->emp1->id,
            'punch_time' => Carbon::parse("{$workDate} 20:00:00", $this->org->timezone ?? 'Asia/Manila')->utc(),
            'direction' => 'out',
            'source' => 'manual',
            'status' => 'valid',
        ]);

        $ot = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => $workDate,
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 120,
            'reason' => 'Release night',
            'status' => 'pending',
        ]);

        // Initial calculation before OT approval -> approved_overtime_minutes should be 0
        $service = app(AttendanceProcessingService::class);
        $record = $service->recalculateDailyAttendance($this->emp1, $workDate);
        $this->assertGreaterThan(0, (int) $record->overtime_minutes);
        $this->assertSame(0, (int) $record->approved_overtime_minutes);

        // Approve OT -> recalculates attendance and populates approved_overtime_minutes
        $this->actingAs($this->hrUser, 'sanctum')
            ->putJson("/api/overtime-requests/{$ot->id}/approve", ['approved_minutes' => 120])
            ->assertOk();

        $record->refresh();
        $this->assertGreaterThan(0, (int) $record->approved_overtime_minutes);

        // HR cancels the approved OT -> must recalculate daily attendance back to 0 approved_overtime_minutes
        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/overtime-requests/{$ot->id}/cancel", [
                'cancellation_reason' => 'Approved in error',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancelled_by', $this->hrUser->id)
            ->assertJsonPath('data.cancellation_reason', 'Approved in error');

        $record->refresh();
        $this->assertSame(0, (int) $record->approved_overtime_minutes);
    }

    public function test_manager_can_cancel_subordinate_approved_ot_but_not_non_subordinate(): void
    {
        $managerRole = Role::where('slug', 'manager')->firstOrFail();
        $managerUser = User::create([
            'name' => 'Team Manager',
            'email' => 'team.manager@camera.hub',
            'password' => 'password',
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $managerUser->roles()->sync([$managerRole->id]);

        $managerEmp = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $managerUser->id,
            'shift_id' => $this->dayShift->id,
            'employee_code' => 'EMP-MGR-OT',
            'first_name' => 'Team',
            'last_name' => 'Manager',
            'employment_status' => 'active',
        ]);

        // emp1 reports to managerEmp; emp2 does not
        $this->emp1->update(['reporting_manager_id' => $managerEmp->id]);

        $subOt = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-16',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'approved_minutes' => 60,
            'reason' => 'Subordinate OT',
            'status' => 'approved',
            'approved_by' => $managerUser->id,
            'approved_at' => now(),
        ]);

        $nonSubOt = OvertimeRequest::create([
            'employee_id' => $this->emp2->id,
            'work_date' => '2026-07-16',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Non-subordinate OT',
            'status' => 'pending',
        ]);

        $this->actingAs($managerUser, 'sanctum')
            ->postJson("/api/overtime-requests/{$subOt->id}/cancel", [
                'reason' => 'Reassigned to next sprint',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Reassigned to next sprint');

        $this->actingAs($managerUser, 'sanctum')
            ->postJson("/api/overtime-requests/{$nonSubOt->id}/cancel")
            ->assertStatus(403);
    }

    public function test_cancellation_blocked_when_payroll_period_is_locked(): void
    {
        $workDate = '2026-08-10';

        $run = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $this->policy->id,
            'run_code' => 'PR-LOCK-OT-01',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 8,
            'cutoff_sequence' => 1,
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-15',
            'status' => 'FINALIZED',
            'finalized_by' => $this->hrUser->id,
            'finalized_at' => now(),
        ]);

        AttendanceRecord::create([
            'employee_id' => $this->emp1->id,
            'shift_id' => $this->dayShift->id,
            'date' => $workDate,
            'status' => 'present',
            'worked_minutes' => 540,
            'overtime_minutes' => 60,
            'approved_overtime_minutes' => 60,
            'locked_by_payroll_run_id' => $run->id,
        ]);

        $ot = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => $workDate,
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'approved_minutes' => 60,
            'reason' => 'Locked period OT',
            'status' => 'approved',
            'approved_by' => $this->hrUser->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/overtime-requests/{$ot->id}/cancel", [
                'cancellation_reason' => 'Attempt on locked run',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PERIOD_LOCKED');

        $this->assertSame('approved', $ot->fresh()->status);
    }

    public function test_cross_tenant_cancellation_is_rejected(): void
    {
        $otherOrg = Organization::create([
            'name' => 'Other Tenant Corp',
            'code' => 'OTHER-TENANT-OT',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $otherHr = User::create([
            'name' => 'Other HR',
            'email' => 'other.hr@tenant.test',
            'password' => 'password',
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]);
        $otherHr->assignRole('hr-manager');

        $ot = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-20',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Tenant A OT',
            'status' => 'pending',
        ]);

        $this->actingAs($otherHr, 'sanctum')
            ->postJson("/api/overtime-requests/{$ot->id}/cancel")
            ->assertStatus(403);

        $this->assertSame('pending', $ot->fresh()->status);
    }

    public function test_invalid_status_cancellation_is_rejected(): void
    {
        $rejectedOt = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-21',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Already rejected',
            'status' => 'rejected',
            'rejection_reason' => 'Not pre-approved',
        ]);

        $this->actingAs($this->hrUser, 'sanctum')
            ->postJson("/api/overtime-requests/{$rejectedOt->id}/cancel")
            ->assertStatus(422);

        $cancelledOt = OvertimeRequest::create([
            'employee_id' => $this->emp1->id,
            'work_date' => '2026-07-22',
            'shift_id' => $this->dayShift->id,
            'requested_minutes' => 60,
            'reason' => 'Already cancelled',
            'status' => 'cancelled',
            'cancellation_reason' => 'First cancel',
            'cancelled_by' => $this->empUser1->id,
            'cancelled_at' => now(),
        ]);

        $this->actingAs($this->empUser1, 'sanctum')
            ->postJson("/api/overtime-requests/{$cancelledOt->id}/cancel")
            ->assertStatus(422);
    }
}
