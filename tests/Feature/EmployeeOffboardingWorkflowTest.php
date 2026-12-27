<?php

namespace Tests\Feature;

use App\Jobs\ProcessScheduledOffboardingsJob;
use App\Jobs\SyncDevicePersonnelJob;
use App\Jobs\SyncPersonnelJob;
use App\Models\AccessGroup;
use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\PayrollItem;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Permission;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\SyncTask;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmployeeOffboardingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::create([
            'name' => 'Offboarding Test Org',
            'code' => 'OFF-ORG',
            'is_active' => true,
        ]);

        $superAdminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Admin', 'is_system' => true]
        );

        $this->admin = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $this->admin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        $this->actingAs($this->admin, 'sanctum');
    }

    public function test_offboarding_atomically_revokes_access_tokens_groups_biometrics_and_preserves_historical_records(): void
    {
        Queue::fake();

        $device = Device::create([
            'device_id' => 'CAM-OFF-01',
            'name' => 'Main Gate Camera',
            'ip_address' => '192.168.10.50',
            'is_active' => true,
        ]);

        $accessGroup = AccessGroup::create([
            'organization_id' => $this->org->id,
            'name' => 'HQ Main Access',
            'code' => 'HQ-MAIN',
            'is_active' => true,
        ]);
        $accessGroup->devices()->attach($device->id);

        $employeeUser = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $employeeUser->createToken('web-session');
        $employeeUser->createToken('mobile-app');
        $this->assertSame(2, $employeeUser->tokens()->count());

        $personnel = Personnel::create([
            'customize_id' => 41001,
            'name' => 'Jane Offboard',
            'person_type' => 0,
        ]);
        $personnel->accessGroups()->attach($accessGroup->id);

        $employee = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $employeeUser->id,
            'personnel_id' => $personnel->id,
            'employee_code' => 'EMP-OFF-001',
            'first_name' => 'Jane',
            'last_name' => 'Offboard',
            'employment_status' => 'active',
            'date_of_joining' => '2025-01-15',
        ]);

        // Historical attendance, telemetry, and payroll records that MUST be preserved
        $accessLog = AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $personnel->customize_id,
            'person_name' => $personnel->name,
            'verify_status' => 1,
            'captured_at' => now()->subDays(2),
        ]);

        $punchId = DB::table('attendance_punches')->insertGetId([
            'employee_id' => $employee->id,
            'access_log_id' => $accessLog->id,
            'device_id' => $device->device_id,
            'punch_time' => now()->subDays(2),
            'direction' => 'in',
            'source' => 'camera_auto',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $recordId = DB::table('attendance_records')->insertGetId([
            'employee_id' => $employee->id,
            'date' => now()->subDays(2)->toDateString(),
            'status' => 'present',
            'total_work_hours' => 8.0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payrollPolicy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Default Bi-Monthly Policy',
            'cycle_type' => 'bi-monthly',
            'is_active' => true,
        ]);

        $payrollRun = PayrollRun::create([
            'organization_id' => $this->org->id,
            'payroll_policy_id' => $payrollPolicy->id,
            'run_code' => 'PR-OFF-2026-01',
            'cycle_type' => 'bi-monthly',
            'period_year' => 2026,
            'period_month' => 12,
            'cutoff_sequence' => 1,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'pay_date' => '2026-12-20',
            'status' => 'FINALIZED',
        ]);

        $payrollItem = PayrollItem::create([
            'payroll_run_id' => $payrollRun->id,
            'employee_id' => $employee->id,
            'pay_basis' => 'monthly',
            'base_rate' => 30000.00,
            'daily_rate' => 1363.6364,
            'hourly_rate' => 170.4545,
            'gross_pay' => 15000.00,
            'net_pay' => 13500.00,
            'status' => 'LOCKED',
        ]);

        // Reset queue fake after setup Personnel::create ADD dispatch
        Queue::fake();

        $response = $this->postJson("/api/employees/{$employee->id}/offboard", [
            'employment_status' => 'resigned',
            'reason' => 'Voluntary resignation',
            'date_of_leaving' => '2026-12-26',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.employment_status', 'resigned')
            ->assertJsonPath('checklist.employee_status_updated', true)
            ->assertJsonPath('checklist.user_deactivated', true)
            ->assertJsonPath('checklist.tokens_revoked', 2)
            ->assertJsonPath('checklist.access_groups_detached', 1)
            ->assertJsonPath('checklist.personnel_revoked', true)
            ->assertJsonPath('checklist.edge_sync_dispatched', true)
            ->assertJsonPath('checklist.historical_records_preserved', true);

        // Verify Employee updated
        $employee->refresh();
        $this->assertSame('resigned', $employee->employment_status);
        $this->assertSame('2026-12-26', $employee->date_of_leaving?->toDateString());

        // Verify User deactivated & Sanctum tokens revoked
        $employeeUser->refresh();
        $this->assertFalse($employeeUser->is_active);
        $this->assertSame(0, $employeeUser->tokens()->count());

        // Verify AccessGroup detached
        $this->assertSame(0, $personnel->accessGroups()->count());

        // Verify Personnel revoked_at & revocation_reason set
        $personnel->refresh();
        $this->assertNotNull($personnel->revoked_at);
        $this->assertSame('Voluntary resignation', $personnel->revocation_reason);
        $this->assertSame(1, $personnel->person_type);

        // Verify SyncPersonnelJob('DELETE') dispatched and NO conflicting EDIT job dispatched
        Queue::assertPushed(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($personnel) {
            return $job->personnelId === $personnel->id && strtoupper($job->action) === 'DELETE';
        });
        Queue::assertNotPushed(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($personnel) {
            return $job->personnelId === $personnel->id && strtoupper($job->action) === 'EDIT';
        });

        // Verify historical records preserved
        $this->assertDatabaseHas('attendance_punches', ['id' => $punchId]);
        $this->assertDatabaseHas('attendance_records', ['id' => $recordId]);
        $this->assertDatabaseHas('payroll_items', ['id' => $payrollItem->id]);
        $this->assertDatabaseHas('access_logs', ['id' => $accessLog->id]);

        // Verify audit trail entry created
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'offboard',
            'auditable_type' => Employee::class,
            'auditable_id' => (string) $employee->id,
        ]);
    }

    public function test_rehire_restores_employee_user_personnel_access_groups_and_dispatches_add_sync(): void
    {
        Queue::fake();

        $accessGroup = AccessGroup::create([
            'organization_id' => $this->org->id,
            'name' => 'Engineering Floor',
            'code' => 'ENG-FLR',
            'is_active' => true,
        ]);

        $employeeUser = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => false,
        ]);

        $personnel = Personnel::create([
            'customize_id' => 41002,
            'name' => 'John Rehire',
            'person_type' => 1,
            'revoked_at' => now()->subDays(10),
            'revocation_reason' => 'Contract ended',
        ]);

        $employee = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $employeeUser->id,
            'personnel_id' => $personnel->id,
            'employee_code' => 'EMP-REHIRE-001',
            'first_name' => 'John',
            'last_name' => 'Rehire',
            'employment_status' => 'terminated',
            'date_of_joining' => '2024-01-01',
            'date_of_leaving' => '2026-12-01',
        ]);

        Queue::fake();

        $response = $this->postJson("/api/employees/{$employee->id}/rehire", [
            'date_of_joining' => '2026-12-27',
            'reason' => 'Rehired for Q1 expansion',
            'access_group_ids' => [$accessGroup->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.employment_status', 'active')
            ->assertJsonPath('checklist.user_reactivated', true)
            ->assertJsonPath('checklist.personnel_restored', true)
            ->assertJsonPath('checklist.access_groups_attached', 1)
            ->assertJsonPath('checklist.edge_sync_dispatched', true);

        $employee->refresh();
        $this->assertSame('active', $employee->employment_status);
        $this->assertNull($employee->date_of_leaving);
        $this->assertSame('2026-12-27', $employee->date_of_joining?->toDateString());

        $employeeUser->refresh();
        $this->assertTrue($employeeUser->is_active);

        $personnel->refresh();
        $this->assertNull($personnel->revoked_at);
        $this->assertNull($personnel->revocation_reason);
        $this->assertSame(0, $personnel->person_type);
        $this->assertSame(1, $personnel->accessGroups()->count());

        Queue::assertPushed(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($personnel) {
            return $job->personnelId === $personnel->id && strtoupper($job->action) === 'ADD';
        });
        Queue::assertNotPushed(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($personnel) {
            return $job->personnelId === $personnel->id && strtoupper($job->action) === 'EDIT';
        });
    }

    public function test_offboard_and_rehire_enforce_authorization_tenant_isolation_and_validation(): void
    {
        Queue::fake();

        $otherOrg = Organization::create([
            'name' => 'Other Org',
            'code' => 'OTH-ORG',
            'is_active' => true,
        ]);

        $otherEmp = Employee::create([
            'organization_id' => $otherOrg->id,
            'employee_code' => 'EMP-OTH-01',
            'first_name' => 'Other',
            'last_name' => 'Tenant',
            'employment_status' => 'active',
        ]);

        // HR user in $this->org with employees.manage cannot offboard/rehire another org's employee
        $hrRole = Role::firstOrCreate(['slug' => 'hr-manager'], ['name' => 'HR Manager']);
        $managePerm = Permission::firstOrCreate(
            ['slug' => 'employees.manage'],
            ['name' => 'Manage Employees', 'group' => 'employees']
        );
        $hrRole->permissions()->syncWithoutDetaching([$managePerm->id]);

        $hrUser = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $hrUser->roles()->syncWithoutDetaching([$hrRole->id]);

        $this->actingAs($hrUser, 'sanctum');
        $this->postJson("/api/employees/{$otherEmp->id}/offboard")->assertForbidden();
        $this->postJson("/api/employees/{$otherEmp->id}/rehire")->assertForbidden();

        // Self-offboarding is rejected with 422
        $selfEmp = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $hrUser->id,
            'employee_code' => 'EMP-SELF-01',
            'first_name' => 'Self',
            'last_name' => 'Admin',
            'employment_status' => 'active',
        ]);
        $this->postJson("/api/employees/{$selfEmp->id}/offboard")->assertStatus(422);

        // Invalid status is rejected with 422
        $sameOrgEmp = Employee::create([
            'organization_id' => $this->org->id,
            'employee_code' => 'EMP-VAL-01',
            'first_name' => 'Valid',
            'last_name' => 'Target',
            'employment_status' => 'active',
        ]);
        $this->postJson("/api/employees/{$sameOrgEmp->id}/offboard", [
            'employment_status' => 'active',
        ])->assertStatus(422);

        // User without employee management permissions gets 403
        $basicUser = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $this->actingAs($basicUser, 'sanctum');
        $this->postJson("/api/employees/{$sameOrgEmp->id}/offboard")->assertForbidden();
        $this->postJson("/api/employees/{$sameOrgEmp->id}/rehire")->assertForbidden();
    }

    public function test_employee_observer_deleting_preserves_attendance_punches_and_records(): void
    {
        Queue::fake();

        $personnel = Personnel::create([
            'customize_id' => 41003,
            'name' => 'Soft Delete Employee',
            'person_type' => 0,
        ]);

        $employee = Employee::create([
            'organization_id' => $this->org->id,
            'personnel_id' => $personnel->id,
            'employee_code' => 'EMP-DEL-001',
            'first_name' => 'Soft',
            'last_name' => 'Delete',
            'employment_status' => 'active',
        ]);

        $punchId = DB::table('attendance_punches')->insertGetId([
            'employee_id' => $employee->id,
            'punch_time' => now()->subDay(),
            'direction' => 'in',
            'source' => 'manual',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $recordId = DB::table('attendance_records')->insertGetId([
            'employee_id' => $employee->id,
            'date' => now()->subDay()->toDateString(),
            'status' => 'present',
            'total_work_hours' => 8.0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $employee->delete();

        $this->assertSoftDeleted('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('attendance_punches', ['id' => $punchId]);
        $this->assertDatabaseHas('attendance_records', ['id' => $recordId]);
    }

    public function test_personnel_auditable_records_changes_while_excluding_photo_base64(): void
    {
        Queue::fake();

        $personnel = Personnel::create([
            'customize_id' => 41004,
            'name' => 'Audited Person',
            'person_type' => 0,
            'photo_base64' => 'data:image/jpeg;base64,HUGE_BASE64_PAYLOAD_INITIAL',
        ]);

        $createAudit = AuditLog::where('auditable_type', Personnel::class)
            ->where('auditable_id', (string) $personnel->id)
            ->where('action', 'create')
            ->latest('id')
            ->first();

        $this->assertNotNull($createAudit);
        $this->assertArrayHasKey('name', $createAudit->new_values);
        $this->assertArrayNotHasKey('photo_base64', $createAudit->new_values);

        // Updating ONLY photo_base64 should not emit a noisy audit log entry
        $auditCountBefore = AuditLog::where('auditable_type', Personnel::class)
            ->where('auditable_id', (string) $personnel->id)
            ->count();

        $personnel->update([
            'photo_base64' => 'data:image/jpeg;base64,HUGE_BASE64_PAYLOAD_UPDATED',
        ]);

        $auditCountAfterPhotoOnly = AuditLog::where('auditable_type', Personnel::class)
            ->where('auditable_id', (string) $personnel->id)
            ->count();
        $this->assertSame($auditCountBefore, $auditCountAfterPhotoOnly);

        // Updating name + photo_base64 records name diff only, excluding photo_base64
        $personnel->update([
            'name' => 'Audited Person Renamed',
            'photo_base64' => 'data:image/jpeg;base64,HUGE_BASE64_PAYLOAD_THIRD',
        ]);

        $updateAudit = AuditLog::where('auditable_type', Personnel::class)
            ->where('auditable_id', (string) $personnel->id)
            ->where('action', 'update')
            ->latest('id')
            ->first();

        $this->assertNotNull($updateAudit);
        $this->assertSame('Audited Person', $updateAudit->old_values['name'] ?? null);
        $this->assertSame('Audited Person Renamed', $updateAudit->new_values['name'] ?? null);
        $this->assertArrayNotHasKey('photo_base64', $updateAudit->old_values ?? []);
        $this->assertArrayNotHasKey('photo_base64', $updateAudit->new_values ?? []);
    }

    public function test_process_scheduled_offboardings_job_processes_due_employees_idempotently_and_is_scheduled(): void
    {
        Queue::fake();

        $dueUser = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
        ]);
        $dueUser->createToken('active-token');

        $duePersonnel = Personnel::create([
            'customize_id' => 41005,
            'name' => 'Due Today',
            'person_type' => 0,
        ]);

        $dueEmployee = Employee::create([
            'organization_id' => $this->org->id,
            'user_id' => $dueUser->id,
            'personnel_id' => $duePersonnel->id,
            'employee_code' => 'EMP-DUE-01',
            'first_name' => 'Due',
            'last_name' => 'Today',
            'employment_status' => 'active',
            'date_of_leaving' => '2026-12-26',
        ]);

        $futurePersonnel = Personnel::create([
            'customize_id' => 41006,
            'name' => 'Future Leaver',
            'person_type' => 0,
        ]);

        $futureEmployee = Employee::create([
            'organization_id' => $this->org->id,
            'personnel_id' => $futurePersonnel->id,
            'employee_code' => 'EMP-FUT-01',
            'first_name' => 'Future',
            'last_name' => 'Leaver',
            'employment_status' => 'active',
            'date_of_leaving' => '2026-12-31',
        ]);

        Queue::fake();

        (new ProcessScheduledOffboardingsJob('2026-12-26'))->handle();

        $dueEmployee->refresh();
        $dueUser->refresh();
        $duePersonnel->refresh();

        $this->assertSame('terminated', $dueEmployee->employment_status);
        $this->assertFalse($dueUser->is_active);
        $this->assertSame(0, $dueUser->tokens()->count());
        $this->assertNotNull($duePersonnel->revoked_at);

        // Future employee remains untouched
        $futureEmployee->refresh();
        $futurePersonnel->refresh();
        $this->assertSame('active', $futureEmployee->employment_status);
        $this->assertNull($futurePersonnel->revoked_at);

        Queue::assertPushed(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($duePersonnel) {
            return $job->personnelId === $duePersonnel->id && strtoupper($job->action) === 'DELETE';
        });

        // Idempotency: second run does NOT re-dispatch DELETE for already-offboarded employee
        Queue::fake();
        (new ProcessScheduledOffboardingsJob('2026-12-26'))->handle();
        Queue::assertNothingPushed();

        // Verify dailyAt('00:05') registration in Laravel Schedule
        $schedule = app(Schedule::class);
        $matched = collect($schedule->events())->first(function ($event) {
            return str_contains($event->description ?? '', ProcessScheduledOffboardingsJob::class)
                && $event->expression === '5 0 * * *';
        });
        $this->assertNotNull($matched, 'ProcessScheduledOffboardingsJob must be scheduled daily at 00:05 (cron 5 0 * * *)');
    }

    public function test_sync_personnel_job_delete_targets_active_devices_for_revoked_personnel_even_when_access_groups_exist(): void
    {
        Queue::fake();

        $device = Device::create([
            'device_id' => 'CAM-ZONE-01',
            'name' => 'Zone A Camera',
            'ip_address' => '192.168.10.60',
            'is_active' => true,
        ]);

        $group = AccessGroup::create([
            'organization_id' => $this->org->id,
            'name' => 'Zone A',
            'code' => 'ZONE-A',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);

        $personnel = Personnel::create([
            'customize_id' => 41007,
            'name' => 'Revoked Zone User',
            'person_type' => 1,
            'revoked_at' => now(),
            'revocation_reason' => 'Offboarded',
        ]);
        // Note: accessGroups intentionally detached (empty)

        Queue::fake();

        (new SyncPersonnelJob($personnel, 'DELETE'))->handle(
            app(\App\Services\CameraMqttService::class),
            app(\App\Services\AccessControlService::class)
        );

        Queue::assertPushed(SyncDevicePersonnelJob::class, function (SyncDevicePersonnelJob $job) use ($device, $personnel) {
            return (int) $job->deviceId === $device->id
                && $job->personnelId === $personnel->id
                && strtoupper($job->action) === 'DELETE';
        });
    }

    public function test_sync_tasks_endpoint_filters_by_personnel_id_and_action(): void
    {
        Queue::fake();

        $device = Device::create([
            'device_id' => 'CAM-TASK-01',
            'name' => 'Task Filter Cam',
            'ip_address' => '192.168.10.70',
            'is_active' => true,
        ]);

        $p1 = Personnel::create(['customize_id' => 41008, 'name' => 'Person One', 'person_type' => 1]);
        $p2 = Personnel::create(['customize_id' => 41009, 'name' => 'Person Two', 'person_type' => 0]);

        SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p1->id,
            'action' => 'DELETE',
            'status' => 'COMPLETED',
        ]);
        SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p1->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
        ]);
        SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p2->id,
            'action' => 'DELETE',
            'status' => 'PENDING',
        ]);

        $resp = $this->getJson("/api/sync-tasks?personnel_id={$p1->id}&action=DELETE");
        $resp->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.personnel_id', $p1->id)
            ->assertJsonPath('data.0.action', 'DELETE');
    }
}
