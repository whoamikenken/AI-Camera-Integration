<?php

namespace Tests\Feature;

use App\Http\Controllers\DeviceCommandController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceImportController;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Employee;
use App\Models\NotificationChannel;
use App\Models\Organization;
use App\Models\OvertimeRequest;
use App\Models\PayrollPolicy;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Personnel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StrangerSnap;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\ImageStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantIsolationPoliciesAndControllerSplitTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $superAdmin;
    private User $adminA;
    private User $adminB;
    private User $employeeUserA;
    private Employee $employeeA;
    private Employee $employeeB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::create([
            'name' => 'Alpha Corp',
            'code' => 'ALPHA',
            'timezone' => 'Asia/Manila',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Beta Corp',
            'code' => 'BETA',
            'timezone' => 'Asia/Manila',
        ]);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $empRole = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Employee']);

        $allPerms = [
            'devices.view', 'devices.manage', 'devices.delete', 'devices.audit',
            'personnel.view', 'personnel.create', 'personnel.edit', 'personnel.delete', 'personnel.sync',
            'visitors.view', 'visitors.manage', 'visitors.checkin', 'visitors.checkout', 'visitors.preregister',
            'attendance.view', 'attendance.manage', 'attendance.approve', 'selfservice.view',
            'payroll.view', 'payroll.manage', 'payroll.approve', 'payroll.finalize', 'payslips.view_own',
            'settings.view', 'settings.manage',
        ];

        $permIds = [];
        foreach ($allPerms as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'group' => explode('.', $slug)[0]]);
            $permIds[$slug] = $perm->id;
        }

        $adminRole->permissions()->sync(array_values($permIds));
        $empRole->permissions()->sync([
            $permIds['selfservice.view'],
            $permIds['payslips.view_own'],
        ]);

        $this->superAdmin = User::factory()->create([
            'organization_id' => null,
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->adminA = User::factory()->create([
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::factory()->create([
            'organization_id' => $this->orgB->id,
            'is_active' => true,
        ]);
        $this->adminB->assignRole($adminRole);

        $this->employeeUserA = User::factory()->create([
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);
        $this->employeeUserA->assignRole($empRole);

        $this->employeeA = Employee::create([
            'organization_id' => $this->orgA->id,
            'user_id' => $this->employeeUserA->id,
            'employee_code' => 'EMP-A-001',
            'first_name' => 'Alice',
            'last_name' => 'Alpha',
            'employment_status' => 'active',
        ]);

        $this->employeeB = Employee::create([
            'organization_id' => $this->orgB->id,
            'employee_code' => 'EMP-B-001',
            'first_name' => 'Bob',
            'last_name' => 'Beta',
            'employment_status' => 'active',
        ]);
    }

    public function test_telemetry_ingest_populates_organization_id_on_access_logs_and_stranger_snaps(): void
    {
        $deviceA = Device::create([
            'device_id' => 'CAM-ORG-A-01',
            'name' => 'Alpha Gate',
            'ip_address' => '192.168.10.1',
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);

        $deviceB = Device::create([
            'device_id' => 'CAM-ORG-B-01',
            'name' => 'Beta Gate',
            'ip_address' => '192.168.20.1',
            'organization_id' => $this->orgB->id,
            'is_active' => true,
        ]);

        Cache::flush();

        $storage = app(ImageStorageService::class);

        (new ProcessTelemetryPacketJob($deviceA->device_id, 'VerifyPush', [
            'info' => [
                'customId' => 1001,
                'persionName' => 'Alice Alpha',
                'VerifyStatus' => 1,
                'similarity1' => 98.5,
                'CreateTime' => now()->toDateTimeString(),
            ],
        ]))->handle($storage);

        (new ProcessTelemetryPacketJob($deviceB->device_id, 'StrSnapPush', [
            'info' => [
                'SnapID' => 555,
                'CreateTime' => now()->toDateTimeString(),
            ],
        ]))->handle($storage);

        $log = AccessLog::where('device_id', $deviceA->device_id)->firstOrFail();
        $snap = StrangerSnap::where('device_id', $deviceB->device_id)->firstOrFail();

        $this->assertSame($this->orgA->id, $log->organization_id);
        $this->assertSame($this->orgB->id, $snap->organization_id);

        // Org A admin sees Org A log, not Org B snap
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/access-logs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.organization_id', $this->orgA->id);

        // Org B admin cannot view Org A access log
        $this->actingAs($this->adminB, 'sanctum')
            ->getJson("/api/access-logs/{$log->id}")
            ->assertForbidden();

        // Org A admin cannot view Org B stranger snap
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/stranger-snaps')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/stranger-snaps/{$snap->id}")
            ->assertForbidden();

        // Super-admin sees both
        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/access-logs/{$log->id}")
            ->assertOk();

        $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/stranger-snaps/{$snap->id}")
            ->assertOk();
    }

    public function test_device_controllers_enforce_tenant_isolation_and_decomposed_routes(): void
    {
        $deviceA = Device::create([
            'device_id' => 'CAM-SPLIT-A',
            'name' => 'Alpha Cam',
            'ip_address' => '10.0.1.10',
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);

        $deviceB = Device::create([
            'device_id' => 'CAM-SPLIT-B',
            'name' => 'Beta Cam',
            'ip_address' => '10.0.2.10',
            'organization_id' => $this->orgB->id,
            'is_active' => true,
        ]);

        // Verify routes resolve to the decomposed controllers
        $routes = Route::getRoutes();
        $this->assertSame(
            DeviceController::class . '@index',
            $routes->match(\Illuminate\Http\Request::create('/api/devices', 'GET'))->getActionName()
        );
        $this->assertSame(
            DeviceCommandController::class . '@reboot',
            $routes->match(\Illuminate\Http\Request::create("/api/devices/{$deviceA->id}/reboot", 'POST'))->getActionName()
        );
        $this->assertSame(
            DeviceCommandController::class . '@streamCredentials',
            $routes->match(\Illuminate\Http\Request::create("/api/devices/{$deviceA->id}/stream-credentials", 'GET'))->getActionName()
        );
        $this->assertSame(
            DeviceImportController::class . '@importPersonnel',
            $routes->match(\Illuminate\Http\Request::create("/api/devices/{$deviceA->id}/import-personnel", 'POST'))->getActionName()
        );
        $this->assertSame(
            DeviceImportController::class . '@audit',
            $routes->match(\Illuminate\Http\Request::create("/api/devices/{$deviceA->id}/audit", 'GET'))->getActionName()
        );

        // Index only returns Org A device for Admin A
        $listRes = $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/devices')
            ->assertOk();
        $ids = collect($listRes->json())->pluck('device_id')->all();
        $this->assertContains('CAM-SPLIT-A', $ids);
        $this->assertNotContains('CAM-SPLIT-B', $ids);

        // Admin A cannot show, update, delete, reboot, stream-credentials, audit, or bulk-reboot Org B device
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceB->id}")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->putJson("/api/devices/{$deviceB->id}", ['name' => 'Hijacked'])->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->deleteJson("/api/devices/{$deviceB->id}")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->postJson("/api/devices/{$deviceB->id}/reboot")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceB->id}/stream-credentials")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceB->id}/audit")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->postJson('/api/devices/bulk-reboot', ['device_ids' => [$deviceB->id]])->assertForbidden();

        // Admin A can operate on Org A device via split controllers
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceA->id}")->assertOk();
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceA->id}/stream-credentials")->assertOk()->assertJsonPath('device_id', 'CAM-SPLIT-A');
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/devices/{$deviceA->id}/audit")->assertOk()->assertJsonPath('success', true);
    }

    public function test_personnel_and_visitor_controllers_enforce_tenant_isolation(): void
    {
        $personnelA = Personnel::create(['name' => 'Alice Alpha', 'person_type' => 0]);
        $personnelB = Personnel::create(['name' => 'Bob Beta', 'person_type' => 0]);
        $this->employeeA->update(['personnel_id' => $personnelA->id]);
        $this->employeeB->update(['personnel_id' => $personnelB->id]);

        // Personnel isolation
        $pList = $this->actingAs($this->adminA, 'sanctum')->getJson('/api/personnel')->assertOk();
        $pIds = collect($pList->json('data'))->pluck('id')->all();
        $this->assertContains($personnelA->id, $pIds);
        $this->assertNotContains($personnelB->id, $pIds);

        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/personnel/{$personnelB->id}")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->putJson("/api/personnel/{$personnelB->id}", ['name' => 'Hack', 'person_type' => 0])->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->deleteJson("/api/personnel/{$personnelB->id}")->assertForbidden();

        // Visitor isolation
        $visitorA = Visitor::create([
            'organization_id' => $this->orgA->id,
            'first_name' => 'Victor',
            'last_name' => 'Alpha',
        ]);
        $visitorB = Visitor::create([
            'organization_id' => $this->orgB->id,
            'first_name' => 'Wendy',
            'last_name' => 'Beta',
        ]);
        $visitB = Visit::create([
            'visitor_id' => $visitorB->id,
            'purpose' => 'meeting',
            'expected_arrival' => now(),
            'status' => 'expected',
        ]);

        $vList = $this->actingAs($this->adminA, 'sanctum')->getJson('/api/visitors')->assertOk();
        $vIds = collect($vList->json('data'))->pluck('id')->all();
        $this->assertContains($visitorA->id, $vIds);
        $this->assertNotContains($visitorB->id, $vIds);

        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/visitors/{$visitorB->id}")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->getJson("/api/visits/{$visitB->id}")->assertForbidden();
        $this->actingAs($this->adminA, 'sanctum')->putJson("/api/visits/{$visitB->id}/check-out")->assertForbidden();
    }

    public function test_policies_authorize_payroll_payslip_overtime_device_and_notification_channel(): void
    {
        $policyA = PayrollPolicy::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Policy',
            'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
            'effective_from' => now()->toDateString(),
            'is_default' => true,
        ]);

        $runA = PayrollRun::create([
            'organization_id' => $this->orgA->id,
            'payroll_policy_id' => $policyA->id,
            'run_code' => 'PR-POL-001',
            'cycle_type' => PayrollPolicy::CYCLE_MONTHLY,
            'period_year' => 2026,
            'period_month' => 12,
            'cutoff_sequence' => 0,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'pay_date' => '2027-01-05',
            'status' => PayrollRun::STATUS_DRAFT,
            'policy_snapshot' => [],
        ]);

        // PayrollRunPolicy
        $this->assertTrue(Gate::forUser($this->adminA)->allows('view', $runA));
        $this->assertTrue(Gate::forUser($this->adminA)->allows('finalize', $runA));
        $this->assertFalse(Gate::forUser($this->adminB)->allows('view', $runA));
        $this->assertFalse(Gate::forUser($this->employeeUserA)->allows('view', $runA));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('finalize', $runA));

        // PayslipPolicy
        $payslipA = new Payslip([
            'employee_id' => $this->employeeA->id,
            'payroll_run_id' => $runA->id,
        ]);
        $payslipA->setRelation('employee', $this->employeeA);

        $this->assertTrue(Gate::forUser($this->employeeUserA)->allows('view', $payslipA));
        $this->assertTrue(Gate::forUser($this->adminA)->allows('view', $payslipA));
        $this->assertFalse(Gate::forUser($this->adminB)->allows('view', $payslipA));

        // OvertimeRequestPolicy (self-approval denied, cross-tenant denied, org admin allowed)
        $otA = OvertimeRequest::create([
            'employee_id' => $this->employeeA->id,
            'work_date' => now()->toDateString(),
            'requested_minutes' => 60,
            'reason' => 'Deploy support',
            'status' => 'pending',
        ]);
        $otA->load('employee');

        $this->assertTrue(Gate::forUser($this->adminA)->allows('approve', $otA));
        $this->assertFalse(Gate::forUser($this->adminB)->allows('approve', $otA));
        $this->assertFalse(Gate::forUser($this->employeeUserA)->allows('approve', $otA));
        $this->assertTrue(Gate::forUser($this->employeeUserA)->allows('cancel', $otA));

        // NotificationChannelPolicy
        $channelA = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Webhook',
            'driver' => NotificationChannel::DRIVER_WEBHOOK,
            'is_active' => true,
            'config' => ['webhook_url' => 'https://example.com/hook'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $this->assertTrue(Gate::forUser($this->adminA)->allows('update', $channelA));
        $this->assertFalse(Gate::forUser($this->adminB)->allows('update', $channelA));
        $this->assertFalse(Gate::forUser($this->adminB)->allows('delete', $channelA));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('delete', $channelA));
    }

    public function test_view_api_docs_gate_restricts_access_in_production_unless_public_docs_enabled(): void
    {
        $originalEnv = app()->environment();

        try {
            // Non-production allows everyone
            config(['scramble.public_docs' => false]);
            $this->assertTrue(Gate::forUser(null)->allows('viewApiDocs'));

            // Production with public_docs = false restricts to admin / super-admin
            app()->detectEnvironment(fn () => 'production');
            config(['scramble.public_docs' => false]);

            $this->assertFalse(Gate::forUser(null)->allows('viewApiDocs'));
            $this->assertFalse(Gate::forUser($this->employeeUserA)->allows('viewApiDocs'));
            $this->assertTrue(Gate::forUser($this->adminA)->allows('viewApiDocs'));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('viewApiDocs'));

            // Production with public_docs = true allows guests
            config(['scramble.public_docs' => true]);
            $this->assertTrue(Gate::forUser(null)->allows('viewApiDocs'));
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
            config(['scramble.public_docs' => false]);
        }
    }

    public function test_camera_import_respects_config_sync_import_in_request(): void
    {
        Queue::fake();

        $deviceA = Device::create([
            'device_id' => 'CAM-IMPORT-CFG',
            'name' => 'Import Config Cam',
            'ip_address' => '10.0.1.99',
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);

        config(['camera.sync_import_in_request' => false]);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/devices/{$deviceA->id}/import-personnel")
            ->assertStatus(202)
            ->assertJsonPath('status', 'QUEUED');
    }
}
