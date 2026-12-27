<?php

namespace Tests\Feature;

use App\Events\EmergencyAlertBroadcasted;
use App\Jobs\SendAdminBotNotificationJob;
use App\Models\AttendancePunch;
use App\Models\BotIntegration;
use App\Models\Department;
use App\Models\Device;
use App\Models\EmergencyEvent;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MusterCheckin;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\Bots\AdminBotNotificationService;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmergencyMusterTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private Location $locA1;
    private Location $locA2;
    private Location $locB1;
    private Department $deptA;
    private Department $deptB;
    private Device $deviceA1;
    private Device $deviceA2;
    private Device $deviceB1;

    protected function setUp(): void
    {
        parent::setUp();

        AdminBotNotificationService::invalidateCache();

        $this->orgA = Organization::create([
            'name' => 'Alpha Corp',
            'code' => 'ALPHA',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $this->orgB = Organization::create([
            'name' => 'Beta Corp',
            'code' => 'BETA',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $this->locA1 = Location::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha HQ',
            'code' => 'A-HQ',
            'is_active' => true,
        ]);

        $this->locA2 = Location::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Warehouse',
            'code' => 'A-WH',
            'is_active' => true,
        ]);

        $this->locB1 = Location::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Beta Tower',
            'code' => 'B-TW',
            'is_active' => true,
        ]);

        $this->deptA = Department::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Engineering',
            'code' => 'ENG-A',
        ]);

        $this->deptB = Department::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Operations',
            'code' => 'OPS-B',
        ]);

        $this->deviceA1 = Device::create([
            'device_id' => 'DEV-A1',
            'name' => 'Alpha HQ Entry Gate',
            'ip_address' => '10.0.1.10',
            'organization_id' => $this->orgA->id,
            'location_id' => $this->locA1->id,
            'device_role' => Device::ROLE_ENTRY,
            'is_active' => true,
        ]);

        $this->deviceA2 = Device::create([
            'device_id' => 'DEV-A2',
            'name' => 'Alpha Warehouse Gate',
            'ip_address' => '10.0.1.11',
            'organization_id' => $this->orgA->id,
            'location_id' => $this->locA2->id,
            'device_role' => Device::ROLE_ENTRY,
            'is_active' => true,
        ]);

        $this->deviceB1 = Device::create([
            'device_id' => 'DEV-B1',
            'name' => 'Beta Tower Gate',
            'ip_address' => '10.0.2.10',
            'organization_id' => $this->orgB->id,
            'location_id' => $this->locB1->id,
            'device_role' => Device::ROLE_ENTRY,
            'is_active' => true,
        ]);
    }

    private function createOrgAdmin(Organization $org, array $permSlugs = ['devices.view', 'devices.manage', 'attendance.view', 'visitors.view']): User
    {
        $role = Role::firstOrCreate(['slug' => 'admin'], [
            'name' => 'Admin',
            'is_system' => true,
        ]);

        $permIds = [];
        foreach ($permSlugs as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $slug,
                'group' => explode('.', $slug)[0],
            ]);
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create([
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function createEmployee(Organization $org, Location $loc, Department $dept, string $code, string $firstName, string $lastName): Employee
    {
        return Employee::create([
            'organization_id' => $org->id,
            'location_id' => $loc->id,
            'department_id' => $dept->id,
            'employee_code' => $code,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'employment_status' => 'active',
            'phone' => '09171234567',
            'emergency_contact_name' => 'Emergency Contact',
            'emergency_contact_phone' => '09179998888',
        ]);
    }

    public function test_computes_live_on_premises_roster_from_punches_and_active_visits(): void
    {
        // Employee 1: punched IN at Alpha HQ -> ON PREMISES
        $empIn = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-001', 'Alice', 'Santos');
        AttendancePunch::create([
            'employee_id' => $empIn->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(45),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        // Employee 2: punched IN then OUT -> NOT ON PREMISES
        $empOut = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-002', 'Bob', 'Reyes');
        AttendancePunch::create([
            'employee_id' => $empOut->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subHours(3),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);
        AttendancePunch::create([
            'employee_id' => $empOut->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(10),
            'direction' => 'out',
            'source' => 'camera_auto',
        ]);

        // Employee 3: punched IN at Alpha Warehouse (locA2) -> ON PREMISES at locA2 only
        $empWarehouse = $this->createEmployee($this->orgA, $this->locA2, $this->deptA, 'EMP-003', 'Carlos', 'Mendoza');
        AttendancePunch::create([
            'employee_id' => $empWarehouse->id,
            'device_id' => $this->deviceA2->device_id,
            'punch_time' => now()->subMinutes(20),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        // Visitor 1: checked_in at Alpha HQ -> ON PREMISES
        $visitorIn = Visitor::create([
            'organization_id' => $this->orgA->id,
            'first_name' => 'Diana',
            'last_name' => 'Cruz',
            'company' => 'Acme Vendors',
            'phone' => '09180001111',
        ]);
        Visit::create([
            'visitor_id' => $visitorIn->id,
            'host_employee_id' => $empIn->id,
            'device_id' => $this->deviceA1->device_id,
            'purpose' => 'meeting',
            'check_in_time' => now()->subMinutes(30),
            'badge_number' => 'V-1001',
            'status' => 'checked_in',
        ]);

        // Visitor 2: checked_out -> NOT ON PREMISES
        $visitorOut = Visitor::create([
            'organization_id' => $this->orgA->id,
            'first_name' => 'Evan',
            'last_name' => 'Lim',
            'company' => 'Courier Co',
        ]);
        Visit::create([
            'visitor_id' => $visitorOut->id,
            'host_employee_id' => $empIn->id,
            'device_id' => $this->deviceA1->device_id,
            'purpose' => 'delivery',
            'check_in_time' => now()->subHours(2),
            'check_out_time' => now()->subHour(),
            'status' => 'checked_out',
        ]);

        // Query all locations for Alpha Corp
        $adminA = $this->createOrgAdmin($this->orgA);
        Sanctum::actingAs($adminA, ['*']);

        $response = $this->getJson('/api/emergency/muster-roster');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_on_premises', 3)
            ->assertJsonPath('data.summary.employees_count', 2)
            ->assertJsonPath('data.summary.visitors_count', 1);

        $names = collect($response->json('data.roster'))->pluck('name')->all();
        $this->assertContains('Alice Santos', $names);
        $this->assertContains('Carlos Mendoza', $names);
        $this->assertContains('Diana Cruz', $names);
        $this->assertNotContains('Bob Reyes', $names);
        $this->assertNotContains('Evan Lim', $names);

        // Filter strictly by Alpha HQ (locA1)
        $hqResponse = $this->getJson("/api/emergency/muster-roster?location_id={$this->locA1->id}");
        $hqResponse->assertOk()
            ->assertJsonPath('data.summary.total_on_premises', 2)
            ->assertJsonPath('data.summary.employees_count', 1)
            ->assertJsonPath('data.summary.visitors_count', 1);

        $hqNames = collect($hqResponse->json('data.roster'))->pluck('name')->all();
        $this->assertContains('Alice Santos', $hqNames);
        $this->assertContains('Diana Cruz', $hqNames);
        $this->assertNotContains('Carlos Mendoza', $hqNames);
    }

    public function test_exports_muster_roster_as_csv_and_pdf(): void
    {
        $emp = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-100', '=Formula', 'Tester');
        AttendancePunch::create([
            'employee_id' => $emp->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(15),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        $adminA = $this->createOrgAdmin($this->orgA);
        Sanctum::actingAs($adminA, ['*']);

        // CSV Export
        $csvResponse = $this->get('/api/emergency/muster-roster/export?format=csv');
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $csvBody = $csvResponse->getContent();
        $this->assertStringContainsString('EMP-100', $csvBody);
        // Formula injection neutralized
        $this->assertStringContainsString("'=Formula Tester", $csvBody);

        // PDF Export via barryvdh/laravel-dompdf
        $pdfResponse = $this->get('/api/emergency/muster-roster/export?format=pdf');
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdfResponse->getContent());
    }

    public function test_triggers_emergency_event_snapshots_roster_broadcasts_and_notifies_admin_bots(): void
    {
        Queue::fake();

        $emp = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-201', 'Grace', 'Tan');
        AttendancePunch::create([
            'employee_id' => $emp->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(30),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        $adminA = $this->createOrgAdmin($this->orgA);

        // Configure verified Telegram bot integration & active muted subscription (critical bypasses mute)
        BotIntegration::create([
            'organization_id' => $this->orgA->id,
            'platform' => BotIntegration::PLATFORM_TELEGRAM,
            'is_active' => true,
            'credentials' => [
                'bot_token' => '123456:TEST-TOKEN',
                'webhook_secret' => 'test-secret-token',
            ],
        ]);

        UserBotSubscription::create([
            'user_id' => $adminA->id,
            'platform' => BotIntegration::PLATFORM_TELEGRAM,
            'platform_user_id' => 'tg-user-999',
            'platform_chat_id' => 'tg-chat-999',
            'status' => UserBotSubscription::STATUS_ACTIVE,
            'categories' => ['all'],
            'min_level' => 'warning',
            'muted_until' => now()->addHours(2), // critical alert MUST still dispatch
            'verified_at' => now()->subDay(),
        ]);

        AdminBotNotificationService::invalidateCache();
        Sanctum::actingAs($adminA, ['*']);

        $response = $this->postJson('/api/emergency/events', [
            'type' => 'fire',
            'location_id' => $this->locA1->id,
            'notes' => 'Smoke alarm triggered on 3rd floor',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.event.type', 'fire')
            ->assertJsonPath('data.event.status', 'active')
            ->assertJsonPath('data.event.location_id', $this->locA1->id)
            ->assertJsonPath('data.summary.total_on_premises', 1)
            ->assertJsonPath('data.summary.unaccounted_count', 1);

        $eventId = $response->json('data.event.id');
        $this->assertDatabaseHas('emergency_events', [
            'id' => $eventId,
            'organization_id' => $this->orgA->id,
            'location_id' => $this->locA1->id,
            'type' => 'fire',
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('muster_checkins', [
            'emergency_event_id' => $eventId,
            'subject_type' => 'employee',
            'subject_id' => $emp->id,
            'status' => 'unaccounted',
        ]);

        // Assert async broadcast on broadcasts queue
        $reflection = new \ReflectionClass(EmergencyAlertBroadcasted::class);
        $this->assertTrue($reflection->implementsInterface(ShouldBroadcast::class));
        $this->assertFalse($reflection->implementsInterface(ShouldBroadcastNow::class));
        Queue::assertPushedOn('broadcasts', BroadcastEvent::class);

        // Assert high-priority admin bot notification dispatched on bot-notifications queue
        Queue::assertPushedOn('bot-notifications', SendAdminBotNotificationJob::class);
    }

    public function test_tap_to_account_checkin_and_resolve_lifecycle(): void
    {
        Event::fake([EmergencyAlertBroadcasted::class]);

        $emp = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-301', 'Hannah', 'Villanueva');
        AttendancePunch::create([
            'employee_id' => $emp->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(25),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        $adminA = $this->createOrgAdmin($this->orgA);
        Sanctum::actingAs($adminA, ['*']);

        $trigger = $this->postJson('/api/emergency/events', [
            'type' => 'lockdown',
            'location_id' => $this->locA1->id,
        ]);
        $trigger->assertCreated();
        $eventId = $trigger->json('data.event.id');

        // Tap-to-account check-off
        $checkin = $this->patchJson("/api/emergency/events/{$eventId}/muster/{$emp->id}", [
            'subject_type' => 'employee',
            'status' => 'accounted',
            'notes' => 'Verified at North Assembly Zone',
        ]);

        $checkin->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.checkin.status', 'accounted')
            ->assertJsonPath('data.summary.accounted_count', 1)
            ->assertJsonPath('data.summary.unaccounted_count', 0)
            ->assertJsonPath('data.summary.completion_percentage', 100);

        $this->assertDatabaseHas('muster_checkins', [
            'emergency_event_id' => $eventId,
            'subject_type' => 'employee',
            'subject_id' => $emp->id,
            'status' => 'accounted',
            'accounted_by' => $adminA->id,
        ]);

        // Resolve event
        $resolve = $this->putJson("/api/emergency/events/{$eventId}/resolve", [
            'notes' => 'All clear verified by fire marshal',
        ]);

        $resolve->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.event.status', 'resolved');

        // Double resolve is rejected
        $this->putJson("/api/emergency/events/{$eventId}/resolve")
            ->assertStatus(422);

        // Check-in update on resolved event is rejected
        $this->patchJson("/api/emergency/events/{$eventId}/muster/{$emp->id}", [
            'subject_type' => 'employee',
            'status' => 'missing',
        ])->assertStatus(422);

        Event::assertDispatched(EmergencyAlertBroadcasted::class, 3);
    }

    public function test_enforces_multi_tenant_isolation_across_organizations(): void
    {
        $empA = $this->createEmployee($this->orgA, $this->locA1, $this->deptA, 'EMP-A1', 'Alpha', 'Worker');
        AttendancePunch::create([
            'employee_id' => $empA->id,
            'device_id' => $this->deviceA1->device_id,
            'punch_time' => now()->subMinutes(10),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        $empB = $this->createEmployee($this->orgB, $this->locB1, $this->deptB, 'EMP-B1', 'Beta', 'Worker');
        AttendancePunch::create([
            'employee_id' => $empB->id,
            'device_id' => $this->deviceB1->device_id,
            'punch_time' => now()->subMinutes(10),
            'direction' => 'in',
            'source' => 'camera_auto',
        ]);

        $eventB = EmergencyEvent::create([
            'organization_id' => $this->orgB->id,
            'location_id' => $this->locB1->id,
            'type' => 'evacuation',
            'status' => EmergencyEvent::STATUS_ACTIVE,
            'triggered_at' => now(),
        ]);

        $adminA = $this->createOrgAdmin($this->orgA);
        Sanctum::actingAs($adminA, ['*']);

        // Org A admin only sees Org A personnel
        $roster = $this->getJson('/api/emergency/muster-roster');
        $roster->assertOk()
            ->assertJsonPath('data.summary.total_on_premises', 1);
        $names = collect($roster->json('data.roster'))->pluck('name')->all();
        $this->assertEquals(['Alpha Worker'], $names);

        // Org A admin cannot query Org B location
        $this->getJson("/api/emergency/muster-roster?location_id={$this->locB1->id}")
            ->assertForbidden();

        // Org A admin cannot query Org B event
        $this->getJson("/api/emergency/muster-roster?event_id={$eventB->id}")
            ->assertForbidden();

        // Org A admin cannot trigger emergency on Org B location
        $this->postJson('/api/emergency/events', [
            'type' => 'lockdown',
            'location_id' => $this->locB1->id,
        ])->assertForbidden();

        // Org A admin cannot resolve Org B event
        $this->putJson("/api/emergency/events/{$eventB->id}/resolve")
            ->assertForbidden();

        // Org A admin cannot check-in on Org B event
        $this->patchJson("/api/emergency/events/{$eventB->id}/muster/{$empB->id}", [
            'subject_type' => 'employee',
            'status' => 'accounted',
        ])->assertForbidden();

        // Org A admin cannot check-in Org B employee on Org A event
        $eventA = EmergencyEvent::create([
            'organization_id' => $this->orgA->id,
            'location_id' => $this->locA1->id,
            'type' => 'drill',
            'status' => EmergencyEvent::STATUS_ACTIVE,
            'triggered_at' => now(),
        ]);

        $this->patchJson("/api/emergency/events/{$eventA->id}/muster/{$empB->id}", [
            'subject_type' => 'employee',
            'status' => 'accounted',
        ])->assertForbidden();
    }
}
