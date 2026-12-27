<?php

namespace Tests\Feature;

use App\Gateways\FakeCameraGateway;
use App\Jobs\SyncDevicePersonnelJob;
use App\Models\AccessGroup;
use App\Models\AccessLog;
use App\Models\AccessScheduleRule;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\DeviceCommand;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessScheduleEvaluator;
use App\Services\CameraMqttService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccessScheduleRuleTest extends TestCase
{
    use RefreshDatabase;

    protected function createOrgScopedUser(Organization $org, array $permissionSlugs = ['devices.view', 'devices.manage']): User
    {
        $role = Role::firstOrCreate(['slug' => 'org-security-' . $org->id], [
            'name' => 'Org Security ' . $org->id,
            'is_system' => false,
        ]);

        $permIds = [];
        foreach ($permissionSlugs as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], [
                'name' => $slug,
                'group' => 'devices',
            ]);
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create([
            'organization_id' => $org->id,
            'is_active' => true,
        ]);
        $user->roles()->syncWithoutDetaching([$role->id]);

        return $user;
    }

    public function test_schedule_rule_crud_and_validation(): void
    {
        $org = Organization::create(['name' => 'Alpha Corp', 'code' => 'ALPHA']);

        // Validation failure: empty days_of_week and invalid timezone
        $badRes = $this->postJson('/api/access-schedule-rules', [
            'name' => 'Invalid Rule',
            'days_of_week' => [],
            'start_time' => '25:99',
            'end_time' => '17:00',
            'timezone' => 'Mars/Olympus',
        ]);
        $badRes->assertStatus(422)
            ->assertJsonValidationErrors(['days_of_week', 'start_time', 'timezone']);

        // Create
        $createRes = $this->postJson('/api/access-schedule-rules', [
            'organization_id' => $org->id,
            'name' => 'Business Hours',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '18:00',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);
        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Business Hours')
            ->assertJsonPath('data.timezone', 'Asia/Manila')
            ->assertJsonPath('data.days_of_week', [1, 2, 3, 4, 5]);

        $ruleId = $createRes->json('id');

        // Index
        $this->getJson('/api/access-schedule-rules?all=true')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        // Show
        $this->getJson("/api/access-schedule-rules/{$ruleId}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $ruleId);

        // Update (normalizes 0 -> 7 for Sunday)
        $this->putJson("/api/access-schedule-rules/{$ruleId}", [
            'name' => 'Extended Hours',
            'days_of_week' => [0, 1, 2, 3, 4, 5],
            'end_time' => '20:00',
        ])->assertStatus(200)
            ->assertJsonPath('data.name', 'Extended Hours')
            ->assertJsonPath('data.days_of_week', [1, 2, 3, 4, 5, 7])
            ->assertJsonPath('data.end_time', '20:00');

        // Delete & verify nullOnDelete FK on access_group_personnel
        $group = AccessGroup::create(['name' => 'Lobby', 'code' => 'ZONE-LOBBY', 'organization_id' => $org->id, 'is_active' => true]);
        $person = Personnel::create(['customize_id' => 7001, 'name' => 'Alice']);
        $group->personnel()->attach($person->id, ['schedule_rule_id' => $ruleId]);

        $this->deleteJson("/api/access-schedule-rules/{$ruleId}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('access_schedule_rules', ['id' => $ruleId]);
        $this->assertDatabaseHas('access_group_personnel', [
            'access_group_id' => $group->id,
            'personnel_id' => $person->id,
            'schedule_rule_id' => null,
        ]);
    }

    public function test_schedule_rule_tenant_isolation(): void
    {
        $orgA = Organization::create(['name' => 'Org A', 'code' => 'ORGA']);
        $orgB = Organization::create(['name' => 'Org B', 'code' => 'ORGB']);

        $userA = $this->createOrgScopedUser($orgA);
        $userB = $this->createOrgScopedUser($orgB);

        $ruleA = AccessScheduleRule::create([
            'organization_id' => $orgA->id,
            'name' => 'Org A Daytime',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '09:00',
            'end_time' => '17:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        $ruleB = AccessScheduleRule::create([
            'organization_id' => $orgB->id,
            'name' => 'Org B Night',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '22:00',
            'end_time' => '06:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        Sanctum::actingAs($userA, ['*']);

        // Index only returns Org A's rule
        $indexRes = $this->getJson('/api/access-schedule-rules?all=true')->assertStatus(200);
        $ids = collect($indexRes->json('data'))->pluck('id')->all();
        $this->assertContains($ruleA->id, $ids);
        $this->assertNotContains($ruleB->id, $ids);

        // Cannot view, update, or delete Org B's rule
        $this->getJson("/api/access-schedule-rules/{$ruleB->id}")->assertStatus(403);
        $this->putJson("/api/access-schedule-rules/{$ruleB->id}", ['name' => 'Tampered'])->assertStatus(403);
        $this->deleteJson("/api/access-schedule-rules/{$ruleB->id}")->assertStatus(403);

        // Cannot create rule in Org B
        $this->postJson('/api/access-schedule-rules', [
            'organization_id' => $orgB->id,
            'name' => 'Cross Tenant Attempt',
            'days_of_week' => [1],
            'start_time' => '08:00',
            'end_time' => '12:00',
        ])->assertStatus(403);

        // Creating without organization_id auto-scopes to Org A
        $created = $this->postJson('/api/access-schedule-rules', [
            'name' => 'Auto Scoped Rule',
            'days_of_week' => [1, 3, 5],
            'start_time' => '08:00',
            'end_time' => '17:00',
        ])->assertStatus(201);
        $this->assertSame($orgA->id, $created->json('data.organization_id'));

        // User B can see Rule B and cannot see Rule A
        Sanctum::actingAs($userB, ['*']);
        $this->getJson("/api/access-schedule-rules/{$ruleB->id}")->assertStatus(200);
        $this->getJson("/api/access-schedule-rules/{$ruleA->id}")->assertStatus(403);
    }

    public function test_access_group_controller_persists_schedule_rule_id_and_dispatches_edit_on_change(): void
    {
        Queue::fake();

        $device = Device::create([
            'device_id' => 'DEV-SCHED-01',
            'name' => 'Server Room Door',
            'ip_address' => '10.0.0.10',
            'is_active' => true,
        ]);
        $person = Personnel::create(['customize_id' => 7101, 'name' => 'Bob Engineer']);
        $rule1 = AccessScheduleRule::create([
            'name' => 'Daytime',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '17:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        $rule2 = AccessScheduleRule::create([
            'name' => 'Evening',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '17:00',
            'end_time' => '22:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        // Store with personnel_schedules map
        $storeRes = $this->postJson('/api/access-groups', [
            'name' => 'Server Room',
            'code' => 'ZONE-SR-01',
            'is_active' => true,
            'device_ids' => [$device->id],
            'personnel_ids' => [$person->id],
            'personnel_schedules' => [
                $person->id => $rule1->id,
            ],
        ])->assertStatus(201);

        $groupId = $storeRes->json('id');

        $this->assertDatabaseHas('access_group_personnel', [
            'access_group_id' => $groupId,
            'personnel_id' => $person->id,
            'schedule_rule_id' => $rule1->id,
        ]);

        // Update schedule_rule_id from rule1 -> rule2 dispatches EDIT sync job
        $this->putJson("/api/access-groups/{$groupId}", [
            'name' => 'Server Room',
            'code' => 'ZONE-SR-01',
            'is_active' => true,
            'device_ids' => [$device->id],
            'personnel_ids' => [$person->id],
            'personnel_schedules' => [
                $person->id => $rule2->id,
            ],
        ])->assertStatus(200);

        $this->assertDatabaseHas('access_group_personnel', [
            'access_group_id' => $groupId,
            'personnel_id' => $person->id,
            'schedule_rule_id' => $rule2->id,
        ]);

        Queue::assertPushed(SyncDevicePersonnelJob::class, function (SyncDevicePersonnelJob $job) use ($device, $person) {
            return $job->deviceId === $device->id
                && $job->personnelId === $person->id
                && $job->action === 'EDIT';
        });
    }

    public function test_evaluator_window_calculation_days_hours_timezone_and_overnight(): void
    {
        $evaluator = app(AccessScheduleEvaluator::class);

        $dayRule = AccessScheduleRule::create([
            'name' => 'Manila Office Hours',
            'days_of_week' => [1, 2, 3, 4, 5], // Mon-Fri
            'start_time' => '09:00',
            'end_time' => '18:00',
            'timezone' => 'Asia/Manila', // UTC+8
            'is_active' => true,
        ]);

        // Wednesday 2026-12-30 03:00 UTC = 11:00 Asia/Manila (INSIDE)
        $insideUtc = Carbon::parse('2026-12-30 03:00:00', 'UTC');
        $this->assertTrue($evaluator->isWithinRule($dayRule, $insideUtc));

        $windowInside = $evaluator->computeWindowForRule($dayRule, $insideUtc);
        $this->assertNotNull($windowInside);
        $this->assertSame(1, $windowInside['temp_valid']);
        $this->assertSame('2026-12-30 09:00:00', $windowInside['valid_begin']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-30 18:00:00', $windowInside['valid_end']->format('Y-m-d H:i:s'));

        // Wednesday 2026-12-30 11:30 UTC = 19:30 Asia/Manila (OUTSIDE - after end_time -> advances to Thursday)
        $afterHoursUtc = Carbon::parse('2026-12-30 11:30:00', 'UTC');
        $this->assertFalse($evaluator->isWithinRule($dayRule, $afterHoursUtc));

        $windowNextDay = $evaluator->computeWindowForRule($dayRule, $afterHoursUtc);
        $this->assertNotNull($windowNextDay);
        $this->assertSame('2026-12-31 09:00:00', $windowNextDay['valid_begin']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 18:00:00', $windowNextDay['valid_end']->format('Y-m-d H:i:s'));

        // Saturday 2026-12-26 04:00 UTC = 12:00 Asia/Manila (OUTSIDE day -> advances to Monday 2026-12-28)
        $weekendUtc = Carbon::parse('2026-12-26 04:00:00', 'UTC');
        $this->assertFalse($evaluator->isWithinRule($dayRule, $weekendUtc));

        $windowMonday = $evaluator->computeWindowForRule($dayRule, $weekendUtc);
        $this->assertNotNull($windowMonday);
        $this->assertSame('2026-12-28 09:00:00', $windowMonday['valid_begin']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28 18:00:00', $windowMonday['valid_end']->format('Y-m-d H:i:s'));

        // Overnight rule: Mon-Fri 22:00 -> 06:00 UTC
        $nightRule = AccessScheduleRule::create([
            'name' => 'Night Maintenance',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '22:00',
            'end_time' => '06:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);

        // Tuesday 2026-12-29 02:30 UTC is inside Monday's 22:00 -> Tuesday 06:00 window
        $earlyTue = Carbon::parse('2026-12-29 02:30:00', 'UTC');
        $this->assertTrue($evaluator->isWithinRule($nightRule, $earlyTue));

        $nightWindow = $evaluator->computeWindowForRule($nightRule, $earlyTue);
        $this->assertNotNull($nightWindow);
        $this->assertSame('2026-12-28 22:00:00', $nightWindow['valid_begin']->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-29 06:00:00', $nightWindow['valid_end']->format('Y-m-d H:i:s'));

        // Tuesday 2026-12-29 14:00 UTC is outside
        $midTue = Carbon::parse('2026-12-29 14:00:00', 'UTC');
        $this->assertFalse($evaluator->isWithinRule($nightRule, $midTue));
    }

    public function test_sync_device_personnel_job_pushes_computed_valid_begin_and_valid_end(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00:00', 'UTC')); // Wednesday

        try {
            $fake = FakeCameraGateway::fake();
            $cameraService = app(CameraMqttService::class);
            $cameraService->setGateway($fake);

            $mqttDevice = Device::create([
                'device_id' => 'CAM-MQTT-SCHED',
                'name' => 'Lab Entrance MQTT',
                'ip_address' => '10.0.1.50',
                'is_active' => true,
            ]);

            $wanDevice = Device::create([
                'device_id' => 'CAM-WAN-SCHED',
                'name' => 'Lab Entrance WAN',
                'ip_address' => '10.0.1.51',
                'protocol_mode' => 'wan_http',
                'is_active' => true,
            ]);

            $person = Personnel::create([
                'customize_id' => 7201,
                'name' => 'Dr. Schedule',
                'temp_valid' => 0,
            ]);

            $rule = AccessScheduleRule::create([
                'name' => 'Lab Window',
                'days_of_week' => [1, 2, 3, 4, 5],
                'start_time' => '08:30',
                'end_time' => '17:30',
                'timezone' => 'UTC',
                'is_active' => true,
            ]);

            $group = AccessGroup::create([
                'name' => 'Bio Lab',
                'code' => 'ZONE-LAB',
                'is_active' => true,
            ]);
            $group->devices()->attach([$mqttDevice->id, $wanDevice->id]);
            $group->personnel()->attach($person->id, ['schedule_rule_id' => $rule->id]);

            // 1. MQTT downlink job pushes tempValid=1 and bounded validBegin/validEnd
            $mqttJob = new SyncDevicePersonnelJob($mqttDevice->id, $person->id, 'ADD');
            $mqttJob->handle($cameraService);

            $fake->assertDispatched('EditPerson', function ($dev, $info) use ($mqttDevice) {
                return $dev->id === $mqttDevice->id
                    && (int) ($info['tempValid'] ?? 0) === 1
                    && ($info['validBegin'] ?? null) === '2026-12-30 08:30:00'
                    && ($info['validEnd'] ?? null) === '2026-12-30 17:30:00';
            });

            // 2. WAN Reverse Poll job enqueues DeviceCommand with Tempvalid=1 and bounded ValidBegin/ValidEnd
            $wanJob = new SyncDevicePersonnelJob($wanDevice->id, $person->id, 'ADD');
            $wanJob->handle($cameraService);

            $cmd = DeviceCommand::where('device_id', $wanDevice->id)->latest('id')->first();
            $this->assertNotNull($cmd);
            $personInfo = $cmd->payload['OperatorInfo']['Personinfo_0'] ?? [];
            $this->assertSame(1, $personInfo['Tempvalid'] ?? null);
            $this->assertSame('2026-12-30T08:30:00', $personInfo['ValidBegin'] ?? null);
            $this->assertSame('2026-12-30T17:30:00', $personInfo['ValidEnd'] ?? null);

            // 3. Original Personnel record in DB remains unmutated
            $person->refresh();
            $this->assertSame(0, (int) $person->temp_valid);
            $this->assertNull($person->valid_begin);
            $this->assertNull($person->valid_end);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_access_log_observer_emits_unauthorized_hours_alert_when_outside_schedule(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-ALERT-01',
            'name' => 'Vault Camera',
            'ip_address' => '10.0.2.10',
            'is_active' => true,
        ]);

        $person = Personnel::create([
            'customize_id' => 7301,
            'name' => 'Charlie Guard',
        ]);

        $rule = AccessScheduleRule::create([
            'name' => 'Vault Daytime Only',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '17:00',
            'timezone' => 'Asia/Manila', // UTC+8
            'is_active' => true,
        ]);

        $group = AccessGroup::create([
            'name' => 'Vault Zone',
            'code' => 'ZONE-VAULT',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);
        $group->personnel()->attach($person->id, ['schedule_rule_id' => $rule->id]);

        // 1. Verification INSIDE allowed window: Wed 2026-12-30 10:00 Asia/Manila -> NO alert
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-30 10:00:00', 'Asia/Manila')->setTimezone(config('app.timezone')),
        ]);

        $this->assertSame(0, DeviceAlert::where('alert_type', 'UNAUTHORIZED_HOURS')->count());

        // 2. Verification OUTSIDE allowed hours: Wed 2026-12-30 21:00 Asia/Manila -> EMITS alert
        $afterHoursLog = AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-30 21:00:00', 'Asia/Manila')->setTimezone(config('app.timezone')),
        ]);

        $alert = DeviceAlert::where('alert_type', 'UNAUTHORIZED_HOURS')->first();
        $this->assertNotNull($alert);
        $this->assertSame($device->device_id, $alert->device_id);
        $this->assertSame('WARNING', $alert->severity);
        $this->assertSame('NEW', $alert->status);
        $this->assertStringContainsString('Charlie Guard', $alert->title);
        $this->assertSame($afterHoursLog->id, $alert->details['access_log_id'] ?? null);
        $this->assertSame($person->id, $alert->details['personnel_id'] ?? null);
        $this->assertContains($rule->id, $alert->details['schedule_rule_ids'] ?? []);

        // 3. Verification on disallowed day (Sunday 2026-12-27 10:00 Asia/Manila) -> EMITS second alert
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-27 10:00:00', 'Asia/Manila')->setTimezone(config('app.timezone')),
        ]);

        $this->assertSame(2, DeviceAlert::where('alert_type', 'UNAUTHORIZED_HOURS')->count());
    }

    public function test_evaluator_short_circuits_without_active_rules_and_caches_warm_lookups(): void
    {
        Cache::flush();

        $device = Device::create([
            'device_id' => 'CAM-CACHE-01',
            'name' => 'Cache Test Gate',
            'ip_address' => '10.0.2.20',
            'is_active' => true,
        ]);

        $person = Personnel::create([
            'customize_id' => 7401,
            'name' => 'Dana Cached',
            'photo_base64' => str_repeat('Z', 1024),
        ]);

        // 1. No active rules -> short-circuits with 0 personnel queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-30 22:00:00', 'UTC')->setTimezone(config('app.timezone')),
        ]);
        $noRuleQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $personnelQueries = array_filter($noRuleQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "personnel"'));
        $this->assertCount(0, $personnelQueries);
        $this->assertFalse(Cache::get(AccessScheduleEvaluator::ACTIVE_RULES_CACHE_KEY));

        // 2. Creating an active rule invalidates the cached flag and evaluates accurately
        $rule = AccessScheduleRule::create([
            'name' => 'Daytime Cache Rule',
            'days_of_week' => [1, 2, 3, 4, 5],
            'start_time' => '08:00',
            'end_time' => '17:00',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
        $this->assertFalse(Cache::has(AccessScheduleEvaluator::ACTIVE_RULES_CACHE_KEY));

        $group = AccessGroup::create([
            'name' => 'Cache Zone',
            'code' => 'ZONE-CACHE',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);
        $group->personnel()->attach($person->id, ['schedule_rule_id' => $rule->id]);

        // Cold scan with active rule: populates per-(device, customize_id) cache without selecting photo_base64
        DB::flushQueryLog();
        DB::enableQueryLog();
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-30 22:00:00', 'UTC')->setTimezone(config('app.timezone')),
        ]);
        $coldRuleQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(1, DeviceAlert::where('alert_type', 'UNAUTHORIZED_HOURS')->count());
        foreach ($coldRuleQueries as $q) {
            if (str_contains(strtolower($q['query']), 'from "personnel"')) {
                $this->assertStringNotContainsString('photo_base64', strtolower($q['query']));
                $this->assertStringNotContainsString('select *', strtolower($q['query']));
            }
        }

        // Warm scan with active rule: 0 personnel queries and still emits UNAUTHORIZED_HOURS alert
        DB::flushQueryLog();
        DB::enableQueryLog();
        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => $person->name,
            'verify_status' => 1,
            'captured_at' => Carbon::parse('2026-12-30 23:00:00', 'UTC')->setTimezone(config('app.timezone')),
        ]);
        $warmRuleQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $warmPersonnelQueries = array_filter($warmRuleQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "personnel"'));
        $this->assertCount(0, $warmPersonnelQueries);
        $this->assertSame(2, DeviceAlert::where('alert_type', 'UNAUTHORIZED_HOURS')->count());

        // Deleting rule invalidates cache
        $rule->delete();
        $this->assertFalse(Cache::has(AccessScheduleEvaluator::ACTIVE_RULES_CACHE_KEY));
    }
}
