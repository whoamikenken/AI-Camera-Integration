<?php

namespace Tests\Feature;

use App\Events\DeviceAuditCompleted;
use App\Gateways\FakeCameraGateway;
use App\Http\Controllers\WanReversePollingController;
use App\Jobs\AuditDeviceJob;
use App\Jobs\BulkPersonnelSyncJob;
use App\Jobs\ProcessAttendancePunchJob;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\CameraMqttService;
use App\Services\CameraService;
use App\Services\ImageStorageService;
use App\Services\VisitorSyncService;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase8TelemetryPerfTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('services.camera.webhook_secret', null);

        $this->org = Organization::create([
            'name' => 'Phase 8 Telemetry Org',
            'code' => 'P8-TEL',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create([
            'organization_id' => $this->org->id,
        ]);

        $adminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrator', 'organization_id' => $this->org->id, 'is_active' => true]
        );
        $this->adminUser->roles()->sync([$adminRole->id]);

        Sanctum::actingAs($this->adminUser, ['*']);
    }

    /**
     * Task 8.3: Eliminate 3-query visitor lookup & SELECT * (photo_base64) fetch on employee scans.
     */
    public function test_task_8_3_telemetry_job_caches_employee_visitor_lookup_and_excludes_photo_base64(): void
    {
        Queue::fake([ProcessAttendancePunchJob::class]);

        $device = Device::create([
            'device_id' => 'CAM-P8-83',
            'name' => 'Gate 83',
            'ip_address' => '192.168.10.83',
            'is_active' => true,
        ]);

        $personnel = Personnel::create([
            'customize_id' => 2101,
            'name' => 'Employee Scan Subject',
            'person_type' => 0,
            'photo_base64' => str_repeat('X', 2048),
        ]);

        $storage = $this->createMock(ImageStorageService::class);
        $payload = [
            '_source' => 'mqtt',
            'info' => [
                'customId' => 2101,
                'personName' => 'Employee Scan Subject',
                'VerifyStatus' => 1,
                'similarity1' => 98.5,
                'time' => now()->format('Y-m-d H:i:s'),
            ],
        ];

        // 1. Cold scan: personnel query must select only id, customize_id, name (never photo_base64 / SELECT *)
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new ProcessTelemetryPacketJob($device->device_id, 'VerifyPush', $payload))->handle($storage);
        $coldQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $personnelSelects = array_values(array_filter(
            $coldQueries,
            fn ($q) => str_contains(strtolower($q['query']), 'from "personnel"') || str_contains(strtolower($q['query']), 'from personnel')
        ));
        $this->assertCount(1, $personnelSelects);
        $this->assertStringNotContainsString('photo_base64', strtolower($personnelSelects[0]['query']));
        $this->assertStringNotContainsString('select *', strtolower($personnelSelects[0]['query']));

        $cached = Cache::get('telemetry_visitor_lookup:2101');
        $this->assertIsArray($cached);
        $this->assertEquals($personnel->id, $cached['personnel_id']);
        $this->assertNull($cached['visitor_id']);

        // 2. Warm scan: 0 queries on personnel, visits, or visitors
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new ProcessTelemetryPacketJob($device->device_id, 'VerifyPush', $payload))->handle($storage);
        $warmQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $lookupQueries = array_filter($warmQueries, function ($q) {
            $sql = strtolower($q['query']);
            return str_contains($sql, 'from "personnel"')
                || str_contains($sql, 'from "visits"')
                || str_contains($sql, 'from "visitors"');
        });
        $this->assertCount(0, $lookupQueries, 'Warm employee telemetry scan must not query personnel, visits, or visitors.');

        // 3. Visitor scan still resolves visitor_id and visit_id accurately
        $visitor = Visitor::create([
            'organization_id' => $this->org->id,
            'first_name' => 'Elena',
            'last_name' => 'Guest',
            'camera_person_sn' => '55001',
        ]);
        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'expected_arrival' => now(),
            'status' => 'checked_in',
        ]);

        $visitorPayload = [
            '_source' => 'mqtt',
            'info' => [
                'customId' => VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET + $visit->id,
                'personName' => 'Elena Guest',
                'VerifyStatus' => 1,
                'time' => now()->format('Y-m-d H:i:s'),
            ],
        ];
        (new ProcessTelemetryPacketJob($device->device_id, 'VerifyPush', $visitorPayload))->handle($storage);

        $this->assertDatabaseHas('access_logs', [
            'device_id' => $device->device_id,
            'visitor_id' => $visitor->id,
            'visit_id' => $visit->id,
        ]);
    }

    /**
     * Task 8.4: Cached GROUP BY fleet counts in DeviceController::index() and constrained personnel + batched counts in VisitorController::listVisits().
     */
    public function test_task_8_4_device_index_uses_cached_group_by_and_list_visits_excludes_photo_base64(): void
    {
        $device1 = Device::create([
            'device_id' => 'CAM-P8-84A',
            'name' => 'Fleet A',
            'ip_address' => '192.168.10.84',
            'is_active' => true,
        ]);
        $device2 = Device::create([
            'device_id' => 'CAM-P8-84B',
            'name' => 'Fleet B',
            'ip_address' => '192.168.10.85',
            'is_active' => true,
        ]);

        AccessLog::create([
            'device_id' => $device1->device_id,
            'customize_id' => 1001,
            'person_name' => 'Alice',
            'verify_status' => 1,
            'captured_at' => now(),
        ]);
        AccessLog::create([
            'device_id' => $device1->device_id,
            'customize_id' => 1002,
            'person_name' => 'Bob',
            'verify_status' => 1,
            'captured_at' => now(),
        ]);
        StrangerSnap::create([
            'device_id' => $device2->device_id,
            'snap_pic_url' => 'snaps/stranger.jpg',
            'captured_at' => now(),
        ]);

        // Part A: Cold DeviceController::index() -> uses GROUP BY, no correlated subquery
        DB::flushQueryLog();
        DB::enableQueryLog();
        $respCold = $this->getJson('/api/devices');
        $coldQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $respCold->assertOk();
        $list = collect($respCold->json());
        $this->assertEquals(2, $list->firstWhere('device_id', 'CAM-P8-84A')['access_logs_count']);
        $this->assertEquals(0, $list->firstWhere('device_id', 'CAM-P8-84A')['stranger_snaps_count']);
        $this->assertEquals(0, $list->firstWhere('device_id', 'CAM-P8-84B')['access_logs_count']);
        $this->assertEquals(1, $list->firstWhere('device_id', 'CAM-P8-84B')['stranger_snaps_count']);

        $deviceSelects = array_values(array_filter($coldQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "devices"')));
        $this->assertNotEmpty($deviceSelects);
        foreach ($deviceSelects as $dq) {
            $this->assertStringNotContainsString('select count(*)', strtolower($dq['query']), 'Device index must not use correlated withCount subqueries.');
        }

        // Warm DeviceController::index() -> 0 queries on access_logs and stranger_snaps
        DB::flushQueryLog();
        DB::enableQueryLog();
        $respWarm = $this->getJson('/api/devices');
        $warmQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $respWarm->assertOk();
        $telemetryCountQueries = array_filter($warmQueries, function ($q) {
            $sql = strtolower($q['query']);
            return str_contains($sql, 'access_logs') || str_contains($sql, 'stranger_snaps');
        });
        $this->assertCount(0, $telemetryCountQueries, 'Warm DeviceController::index() must serve fleet counts from cache.');

        // Part B: VisitorController::listVisits() -> constrains personnel columns & replaces correlated withCount('accessLogs')
        $visitor = Visitor::create([
            'organization_id' => $this->org->id,
            'first_name' => 'Grace',
            'last_name' => 'Hopper',
            'company' => 'Navy Labs',
            'phone' => '09170001111',
        ]);
        $personnel = Personnel::create([
            'customize_id' => 900555,
            'name' => 'Grace Hopper',
            'person_type' => 0,
            'photo_path' => 'visitors/grace.jpg',
            'photo_base64' => 'HUGE_PHOTO_BASE64_SHOULD_NOT_BE_SELECTED',
        ]);
        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'personnel_id' => $personnel->id,
            'badge_number' => 'BADGE-84',
            'purpose' => 'Audit Meeting',
            'expected_arrival' => now(),
            'status' => 'checked_in',
        ]);
        AccessLog::create([
            'device_id' => $device1->device_id,
            'visitor_id' => $visitor->id,
            'visit_id' => $visit->id,
            'customize_id' => $personnel->customize_id,
            'person_name' => 'Grace Hopper',
            'verify_status' => 1,
            'captured_at' => now(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $visitsResp = $this->getJson('/api/visits');
        $visitQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $visitsResp->assertOk();
        $visitRow = collect($visitsResp->json('data'))->firstWhere('id', $visit->id);
        $this->assertNotNull($visitRow);
        $this->assertEquals(1, $visitRow['access_logs_count']);
        $this->assertArrayNotHasKey('photo_base64', $visitRow['personnel']);

        $personnelQueries = array_values(array_filter($visitQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "personnel"')));
        $this->assertNotEmpty($personnelQueries);
        foreach ($personnelQueries as $pq) {
            $this->assertStringNotContainsString('photo_base64', strtolower($pq['query']));
            $this->assertStringNotContainsString('select *', strtolower($pq['query']));
        }

        $mainVisitQueries = array_values(array_filter($visitQueries, fn ($q) => str_contains(strtolower($q['query']), 'from "visits"') && str_contains(strtolower($q['query']), 'order by')));
        foreach ($mainVisitQueries as $mvq) {
            $this->assertStringNotContainsString('select count(*)', strtolower($mvq['query']), 'listVisits must not use correlated withCount(accessLogs).');
        }
    }

    /**
     * Task 8.5: SARGable visitor & visit search without LOWER(COALESCE(...)) or leading wildcards.
     */
    public function test_task_8_5_visitor_search_uses_sargable_prefix_predicates(): void
    {
        $visitor = Visitor::create([
            'organization_id' => $this->org->id,
            'first_name' => 'Jane',
            'last_name' => 'Sterling',
            'company' => 'Quantum Corp',
            'phone' => '09981234567',
            'email' => 'jane.sterling@quantum.test',
        ]);

        Visit::create([
            'visitor_id' => $visitor->id,
            'badge_number' => 'V-85001',
            'purpose' => 'Architecture Review',
            'expected_arrival' => now(),
            'status' => 'expected',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $respByBadge = $this->getJson('/api/visits?search=V-850');
        $respByFullName = $this->getJson('/api/visits?search=Jane%20Sterling');
        $respVisitors = $this->getJson('/api/visitors?search=Quantum');
        $respQuick = $this->getJson('/api/visitors/search?q=0998123');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $respByBadge->assertOk();
        $this->assertCount(1, $respByBadge->json('data'));

        $respByFullName->assertOk();
        $this->assertCount(1, $respByFullName->json('data'));

        $respVisitors->assertOk();
        $this->assertCount(1, $respVisitors->json('data'));

        $respQuick->assertOk();
        $this->assertCount(1, $respQuick->json('data'));

        $searchQueries = array_filter($queries, fn ($q) => str_contains(strtolower($q['query']), 'like'));
        $this->assertNotEmpty($searchQueries);
        foreach ($searchQueries as $sq) {
            $sql = strtolower($sq['query']);
            $this->assertStringNotContainsString('lower(coalesce', $sql, 'Search must not use non-SARGable LOWER(COALESCE(...)).');
            $this->assertStringNotContainsString("|| ' ' ||", $sql, 'Search must not use non-SARGable string concatenation.');
            foreach ($sq['bindings'] as $binding) {
                if (is_string($binding) && str_contains($binding, '%')) {
                    $this->assertStringStartsNotWith('%', $binding, 'Search must use prefix matching instead of leading wildcard.');
                }
            }
        }
    }

    /**
     * Task 8.6: Atomic DeviceCommand::nextTaskId() and DeviceObserver-invalidated device_meta:{$deviceId} caching.
     */
    public function test_task_8_6_device_command_next_task_id_and_cached_device_meta_invalidation(): void
    {
        Queue::fake([ProcessTelemetryPacketJob::class]);

        $device = Device::create([
            'device_id' => 'CAM-P8-86',
            'name' => 'WAN Reverse Poll Cam',
            'scheme' => 'wan_http',
            'protocol_mode' => 'wan_http',
            'ip_address' => '127.0.0.1',
            'username' => 'camadmin',
            'password' => 'secret-pass-1',
            'is_active' => true,
        ]);

        // DeviceObserver must warm device_meta:{$deviceId} on save without storing plaintext password
        $meta = Cache::get('device_meta:CAM-P8-86');
        $this->assertIsArray($meta);
        $this->assertTrue($meta['is_active']);
        $this->assertNotEquals('secret-pass-1', $meta['password_encrypted']);

        // Monotonic nextTaskId via WanReversePollingController::enqueueCommand
        $cmd1 = WanReversePollingController::enqueueCommand($device, 'GetSysParam');
        $cmd2 = WanReversePollingController::enqueueCommand($device, 'GetSysParam');
        $this->assertGreaterThan(0, $cmd1->task_id);
        $this->assertEquals($cmd1->task_id + 1, $cmd2->task_id);

        // Pre-warm heartbeat throttle so only auth/lookup runs on repeated WAN reverse poll & HTTP webhook
        Cache::put('device_hb_throttle:CAM-P8-86', true, 60);

        // WAN reverse poll heartbeat should perform 0 SELECTs on devices table
        DB::flushQueryLog();
        DB::enableQueryLog();
        $hbResp = $this->postJson('/crane/heartbeat/CAM-P8-86', [
            'info' => ['DeviceID' => 'CAM-P8-86'],
            'data' => ['TaskId' => 0, 'StateCode' => 0],
        ], ['X-Camera-Secret' => 'secret-pass-1']);
        $hbQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $hbResp->assertOk();
        $this->assertEquals($cmd1->task_id, $hbResp->json('TaskId'));
        $deviceSelects = array_filter($hbQueries, fn ($q) => str_starts_with(strtolower(trim($q['query'])), 'select') && str_contains(strtolower($q['query']), 'from "devices"'));
        $this->assertCount(0, $deviceSelects, 'WAN reverse polling heartbeat must read device metadata from cache.');

        // HTTP webhook verify should also perform 0 SELECTs on devices table
        DB::flushQueryLog();
        DB::enableQueryLog();
        $verifyResp = $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'info' => [
                'DeviceID' => 'CAM-P8-86',
                'RecordID' => 8601,
                'CustomizeID' => 101,
                'CreateTime' => now()->format('Y-m-d H:i:s'),
            ],
        ], ['X-Camera-Secret' => 'secret-pass-1']);
        $verifyQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $verifyResp->assertOk();
        $webhookDeviceSelects = array_filter($verifyQueries, fn ($q) => str_starts_with(strtolower(trim($q['query'])), 'select') && str_contains(strtolower($q['query']), 'from "devices"'));
        $this->assertCount(0, $webhookDeviceSelects, 'HttpWebhookController::handleVerify must read device metadata from cache.');

        // DeviceObserver invalidation: updating password & deactivating immediately takes effect
        $device->update(['password' => 'secret-pass-2', 'is_active' => false]);

        $deniedOldPass = $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'info' => ['DeviceID' => 'CAM-P8-86', 'RecordID' => 8602],
        ], ['X-Camera-Secret' => 'secret-pass-1']);
        $deniedOldPass->assertStatus(401);

        $deniedInactive = $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'info' => ['DeviceID' => 'CAM-P8-86', 'RecordID' => 8603],
        ], ['X-Camera-Secret' => 'secret-pass-2']);
        $deniedInactive->assertStatus(403);

        // Deleting device forgets device_meta cache key
        $device->delete();
        $this->assertFalse(Cache::has('device_meta:CAM-P8-86'));
    }

    /**
     * Task 8.10: Offload fresh device audit to async AuditDeviceJob with DeviceAuditCompleted broadcast.
     */
    public function test_task_8_10_device_audit_fresh_offloads_to_async_job_and_broadcasts_completion(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-P8-810',
            'name' => 'Audit Async Cam',
            'ip_address' => '192.168.10.110',
            'is_active' => true,
        ]);

        // 1. With Queue::fake, GET /audit?fresh=1 dispatches AuditDeviceJob and returns 202 immediately without synchronous MQTT calls
        Queue::fake([AuditDeviceJob::class]);
        $fakeGateway = FakeCameraGateway::fake();

        $resp = $this->getJson("/api/devices/{$device->id}/audit?fresh=1");
        $resp->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('audit_status', 'QUEUED')
            ->assertJsonPath('refresh_queued', true)
            ->assertJsonStructure(['task_token', 'device', 'audit', 'realtime_hardware', 'face_audit']);

        Queue::assertPushed(AuditDeviceJob::class, function (AuditDeviceJob $job) use ($device) {
            return $job->device->id === $device->id && $job->queue === 'camera-sync';
        });
        $fakeGateway->assertNotDispatched('SearchPersonList');

        $taskToken = $resp->json('task_token');

        // 2. Execute AuditDeviceJob directly -> populates caches, avoids duplicate GetDeviceInformation/GetMQTTconfig calls, broadcasts DeviceAuditCompleted
        Event::fake([DeviceAuditCompleted::class]);

        $fakeGateway = FakeCameraGateway::fake([
            'SearchPersonList' => [
                'success' => true,
                'code' => 200,
                'data' => [
                    'operator' => 'SearchPersonList-Ack',
                    'code' => 200,
                    'info' => [
                        'PersonNum' => 1,
                        'Personinfo_0' => ['CustomizeID' => 3001, 'Name' => 'Edge User 3001', 'PersonType' => 0],
                    ],
                ],
            ],
            'GetDeviceInformation' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['Firmware' => 'v8.10']],
            ],
            'GetMQTTconfig' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['SubscribeAddr' => 'https://hub.p8.test']],
            ],
            'GetCount' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['TotalCount' => 12]],
            ],
        ]);

        $job = new AuditDeviceJob($device, $this->adminUser->id, $taskToken);
        $job->handle(app(CameraService::class));

        $this->assertEquals('COMPLETED', Cache::get("device_audit_task:{$taskToken}")['status']);
        $this->assertTrue(Cache::has("camera_audit_hardware:{$device->device_id}"));
        $this->assertEquals(['3001'], Cache::get("camera_edge_roster:{$device->device_id}"));

        // Verify redundant MQTT calls were eliminated (GetDeviceInformation and GetMQTTconfig each dispatched once)
        $fakeGateway->assertDispatchedTimes('GetDeviceInformation', 1);
        $fakeGateway->assertDispatchedTimes('GetMQTTconfig', 1);

        Event::assertDispatched(DeviceAuditCompleted::class, function (DeviceAuditCompleted $event) use ($device, $taskToken) {
            return $event instanceof ShouldBroadcast
                && $event->broadcastQueue === 'broadcasts'
                && $event->deviceId === $device->device_id
                && $event->taskToken === $taskToken
                && $event->status === 'completed';
        });

        // 3. Subsequent cached GET /audit reads the job-populated hardware snapshot with 0 MQTT calls
        $cachedResp = $this->getJson("/api/devices/{$device->id}/audit");
        $cachedResp->assertOk()
            ->assertJsonPath('realtime_hardware.device_info.Firmware', 'v8.10')
            ->assertJsonPath('realtime_hardware.subscribe_info.SubscribeAddr', 'https://hub.p8.test')
            ->assertJsonPath('realtime_hardware.flow_count.TotalCount', 12)
            ->assertJsonPath('face_audit.camera_personnel.0.customize_id', 3001);
    }

    /**
     * Task 8.11: BulkPersonnelSyncJob batches SyncTask inserts in both MQTT and WAN Reverse Poll modes.
     */
    public function test_task_8_11_bulk_personnel_sync_batches_sync_task_inserts(): void
    {
        $mqttDevice = Device::create([
            'device_id' => 'CAM-P8-MQTT-811',
            'name' => 'MQTT Bulk Cam',
            'protocol_mode' => 'mqtt',
            'ip_address' => '192.168.10.111',
            'is_active' => true,
        ]);

        $wanDevice = Device::create([
            'device_id' => 'CAM-P8-WAN-811',
            'name' => 'WAN Bulk Cam',
            'scheme' => 'wan_http',
            'protocol_mode' => 'wan_http',
            'ip_address' => '192.168.10.112',
            'is_active' => true,
        ]);

        $personnelIds = [];
        for ($i = 1; $i <= 8; $i++) {
            $p = Personnel::withoutEvents(fn () => Personnel::create([
                'customize_id' => 6100 + $i,
                'person_uuid' => (string) \Illuminate\Support\Str::uuid(),
                'name' => "Bulk Person {$i}",
                'person_type' => 0,
            ]));
            $personnelIds[] = $p->id;
        }

        // 1. MQTT Bulk Sync -> 1 batched INSERT into sync_tasks for 8 persons
        FakeCameraGateway::fake([
            'AddPersons' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['AddErrInfo' => []]],
            ],
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        (new BulkPersonnelSyncJob($personnelIds, null, 'sync', $mqttDevice->id))
            ->handle(app(CameraMqttService::class));
        $mqttQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $mqttSyncInserts = array_filter($mqttQueries, fn ($q) => str_starts_with(strtolower(trim($q['query'])), 'insert into "sync_tasks"'));
        $this->assertCount(1, $mqttSyncInserts, 'MQTT bulk sync must insert all chunk SyncTasks in a single batched INSERT.');
        $this->assertEquals(8, SyncTask::where('device_id', $mqttDevice->device_id)->where('status', 'COMPLETED')->count());

        // 2. WAN Reverse Poll Bulk Sync -> 1 batched INSERT into sync_tasks + DeviceCommand linked to all 8 sync_task_ids
        DB::flushQueryLog();
        DB::enableQueryLog();
        (new BulkPersonnelSyncJob($personnelIds, null, 'sync', $wanDevice->id))
            ->handle(app(CameraMqttService::class));
        $wanQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $wanSyncInserts = array_filter($wanQueries, fn ($q) => str_starts_with(strtolower(trim($q['query'])), 'insert into "sync_tasks"'));
        $this->assertCount(1, $wanSyncInserts, 'WAN reverse poll bulk sync must insert chunk SyncTasks in a single batched INSERT.');

        $wanCmd = DeviceCommand::where('device_id', $wanDevice->id)->where('operator', 'AddPersons')->first();
        $this->assertNotNull($wanCmd);
        $this->assertCount(8, $wanCmd->payload['sync_task_ids'] ?? []);
        $this->assertEquals(8, SyncTask::whereIn('id', $wanCmd->payload['sync_task_ids'])->where('status', 'PROCESSING')->count());
    }

    /**
     * Task 8.12: HttpWebhookController strips original raw image keys before attaching snap_pic_base64/scene_pic_base64.
     */
    public function test_task_8_12_http_webhook_strips_duplicate_raw_image_keys_before_queuing(): void
    {
        Queue::fake([ProcessTelemetryPacketJob::class]);

        Device::create([
            'device_id' => 'CAM-P8-812',
            'name' => 'Webhook Dedup Cam',
            'ip_address' => '127.0.0.1',
            'password' => 'hook-secret',
            'is_active' => true,
        ]);

        $snapB64 = 'data:image/jpeg;base64,' . base64_encode('snap-image-bytes');
        $sceneB64 = 'data:image/jpeg;base64,' . base64_encode('scene-image-bytes');

        // 1. /Subscribe/Verify
        $verifyRes = $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'SanpPic' => $snapB64,
            'ScenePic' => $sceneB64,
            'info' => [
                'DeviceID' => 'CAM-P8-812',
                'RecordID' => 81201,
                'CustomizeID' => 101,
                'CreateTime' => now()->format('Y-m-d H:i:s'),
                'SnapPic' => $snapB64,
                'Pic' => $snapB64,
                'TemPic' => $sceneB64,
            ],
        ], ['X-Camera-Secret' => 'hook-secret']);
        $verifyRes->assertOk();

        Queue::assertPushed(ProcessTelemetryPacketJob::class, function (ProcessTelemetryPacketJob $job) use ($snapB64, $sceneB64) {
            if ($job->operator !== 'VerifyPush') {
                return false;
            }
            $p = $job->payload;
            $info = $p['info'] ?? [];

            return ($p['snap_pic_base64'] ?? null) === $snapB64
                && ($p['scene_pic_base64'] ?? null) === $sceneB64
                && !array_key_exists('SanpPic', $p)
                && !array_key_exists('ScenePic', $p)
                && !array_key_exists('SnapPic', $info)
                && !array_key_exists('Pic', $info)
                && !array_key_exists('TemPic', $info);
        });

        // 2. /Subscribe/Snap
        $snapRes = $this->postJson('/Subscribe/Snap', [
            'operator' => 'StrSnapPush',
            'SnapPic' => $snapB64,
            'TemPic' => $sceneB64,
            'info' => [
                'DeviceID' => 'CAM-P8-812',
                'SnapID' => 81202,
                'CreateTime' => now()->format('Y-m-d H:i:s'),
                'SanpPic' => $snapB64,
                'ScenePic' => $sceneB64,
            ],
        ], ['X-Camera-Secret' => 'hook-secret']);
        $snapRes->assertOk();

        Queue::assertPushed(ProcessTelemetryPacketJob::class, function (ProcessTelemetryPacketJob $job) use ($snapB64, $sceneB64) {
            if ($job->operator !== 'StrSnapPush') {
                return false;
            }
            $p = $job->payload;
            $info = $p['info'] ?? [];

            return ($p['snap_pic_base64'] ?? null) === $snapB64
                && ($p['scene_pic_base64'] ?? null) === $sceneB64
                && !array_key_exists('SnapPic', $p)
                && !array_key_exists('TemPic', $p)
                && !array_key_exists('SanpPic', $info)
                && !array_key_exists('ScenePic', $info);
        });
    }
}
