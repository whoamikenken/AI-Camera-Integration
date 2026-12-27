<?php

namespace Tests\Feature;

use App\Console\Commands\MqttListenCommand;
use App\Events\DeviceAlertReceived;
use App\Events\DeviceCommandCompleted;
use App\Events\ImportPersonnelCompleted;
use App\Events\VisitorDetected;
use App\Gateways\FakeCameraGateway;
use App\Gateways\MqttCameraGateway;
use App\Http\Controllers\DeviceCommandController;
use App\Http\Controllers\DeviceImportController;
use App\Http\Controllers\HttpWebhookController;
use App\Http\Controllers\WanReversePollingController;
use App\Http\Middleware\SecurityHeaders;
use App\Jobs\BulkPersonnelSyncJob;
use App\Jobs\ImportCameraPersonnelJob;
use App\Jobs\ProcessAttendancePunchJob;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Jobs\ReapExpiredDeviceCommandsJob;
use App\Jobs\SyncDevicePersonnelJob;
use App\Models\AccessGroup;
use App\Models\AccessLog;
use App\Models\BulkCampaign;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\DeviceCommand;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AccessControlService;
use App\Services\CameraService;
use App\Services\ImageStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PhpMqtt\Client\MqttClient;
use Tests\TestCase;

class Subsystem1M2CompletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('biometrics');
    }

    public function test_mqtt_stranger_snap_dedup_handles_array_target_pos_without_crash(): void
    {
        Queue::fake([ProcessTelemetryPacketJob::class]);

        Device::create([
            'device_id' => 'CAM-SNAP-ARR',
            'name' => 'Snap Array Cam',
            'ip_address' => '192.168.1.50',
            'is_active' => true,
        ]);

        $mqttMock = \Mockery::mock(MqttClient::class);
        $mqttMock->shouldReceive('isConnected')->andReturn(true);

        $command = new class extends MqttListenCommand {
            public function feed(string $topic, string $raw, MqttClient $mqtt, ImageStorageService $storage): void
            {
                $this->handleMessage($topic, $raw, $mqtt, $storage);
            }
        };

        $payload = json_encode([
            'operator' => 'StrSnapPush',
            'info' => [
                'facesluiceId' => 'CAM-SNAP-ARR',
                'time' => '2026-12-21T08:00:00',
                'targetPosInScene' => [0, 0, 1161, 1080],
            ],
        ]);

        $storage = app(ImageStorageService::class);
        $command->feed('mqtt/face/CAM-SNAP-ARR/Snap', $payload, $mqttMock, $storage);
        $command->feed('mqtt/face/CAM-SNAP-ARR/Snap', $payload, $mqttMock, $storage);

        Queue::assertPushed(ProcessTelemetryPacketJob::class, 1);
    }

    public function test_mqtt_listener_handles_set_sys_param_ack(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-SYS-ACK',
            'name' => 'SysParam Cam',
            'ip_address' => '192.168.1.51',
            'is_active' => true,
        ]);

        $cmd = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'CMD-SYS-999',
            'operator' => 'SetSysParam',
            'status' => 'pending',
            'dispatched_at' => now(),
        ]);

        $mqttMock = \Mockery::mock(MqttClient::class);
        $command = new class extends MqttListenCommand {
            public function feed(string $topic, string $raw, MqttClient $mqtt, ImageStorageService $storage): void
            {
                $this->handleMessage($topic, $raw, $mqtt, $storage);
            }
        };

        $ack = json_encode([
            'operator' => 'SetSysParam-Ack',
            'messageId' => 'CMD-SYS-999',
            'code' => 200,
            'info' => [
                'facesluiceId' => 'CAM-SYS-ACK',
                'result' => 'ok',
            ],
        ]);

        $command->feed('mqtt/face/CAM-SYS-ACK/Ack', $ack, $mqttMock, app(ImageStorageService::class));

        $cmd->refresh();
        $this->assertEquals('completed', $cmd->status);
        $this->assertNotNull(Cache::get('mqtt_ack:CMD-SYS-999'));
    }

    public function test_stranger_snap_job_emits_throttled_notification(): void
    {
        $user = $this->authenticatedUser;
        Device::create([
            'device_id' => 'CAM-STR-NOTIF',
            'name' => 'Lobby Cam',
            'ip_address' => '192.168.1.52',
            'is_active' => true,
        ]);

        $job1 = new ProcessTelemetryPacketJob('CAM-STR-NOTIF', 'StrSnapPush', [
            'operator' => 'StrSnapPush',
            'info' => ['time' => '2026-12-21T09:00:00'],
            'SanpPic' => 'data:image/jpeg;base64,' . base64_encode('img1'),
        ]);
        $job1->handle(app(ImageStorageService::class));

        $job2 = new ProcessTelemetryPacketJob('CAM-STR-NOTIF', 'StrSnapPush', [
            'operator' => 'StrSnapPush',
            'info' => ['time' => '2026-12-21T09:00:05'],
            'SanpPic' => 'data:image/jpeg;base64,' . base64_encode('img2'),
        ]);
        $job2->handle(app(ImageStorageService::class));

        $this->assertEquals(2, StrangerSnap::where('device_id', 'CAM-STR-NOTIF')->count());
        $this->assertEquals(
            1,
            DB::table('notifications')
                ->where('notifiable_id', $user->id)
                ->where('data', 'like', '%"category":"stranger"%')
                ->count()
        );
    }

    public function test_http_webhook_heartbeat_enforces_auth_in_production_even_for_existing_device(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config(['services.camera.webhook_secret' => null]);

        Device::create([
            'device_id' => 'CAM-PROD-HB',
            'name' => 'Prod Cam',
            'ip_address' => '203.0.113.88',
            'is_active' => true,
        ]);

        $res = $this->postJson('/api/Subscribe/heartbeat', [
            'info' => ['DeviceID' => 'CAM-PROD-HB'],
        ], ['REMOTE_ADDR' => '198.51.100.77']);

        $this->assertEquals(401, $res->status());
    }

    public function test_http_webhook_verify_parity_malformed_timestamp_null_similarity_and_visitor_resolution(): void
    {
        Event::fake([VisitorDetected::class]);
        Queue::fake([ProcessAttendancePunchJob::class]);
        config(['services.camera.webhook_secret' => null]);

        Device::create([
            'device_id' => 'CAM-HTTP-PARITY',
            'name' => 'Lobby HTTP Cam',
            'ip_address' => '127.0.0.1',
            'is_active' => true,
        ]);

        $visitor = Visitor::create([
            'first_name' => 'Grace',
            'last_name' => 'Visitor',
            'phone' => '09171234567',
            'camera_person_sn' => '900055',
        ]);
        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'purpose' => 'Demo',
            'status' => 'checked_in',
            'expected_arrival' => now(),
            'check_in_time' => now(),
        ]);

        // 1. Visitor + malformed timestamp + absent Similarity (ID card swipe) + nested info pic
        $resVisitor = $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'info' => [
                'DeviceID' => 'CAM-HTTP-PARITY',
                'PersonID' => 55,
                'CustomizeID' => 900055,
                'VerifyStatus' => 1,
                'VerfyType' => 2,
                'CreateTime' => 'INVALID-CAMERA-TIMESTAMP',
                'SanpPic' => 'data:image/jpeg;base64,' . base64_encode('visitor-snap'),
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1']);

        $resVisitor->assertStatus(200);

        $log = AccessLog::where('device_id', 'CAM-HTTP-PARITY')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->similarity);
        $this->assertEquals($visitor->id, $log->visitor_id);
        $this->assertEquals($visit->id, $log->visit_id);
        $this->assertNotNull($log->snap_pic_url);

        Event::assertDispatched(VisitorDetected::class);
        Queue::assertNotPushed(ProcessAttendancePunchJob::class);
    }

    public function test_http_webhook_offloads_to_camera_telemetry_queue_and_handles_ai_alerts_and_push_video(): void
    {
        config(['services.camera.webhook_secret' => null]);

        Device::create([
            'device_id' => 'CAM-HTTP-ALERT',
            'name' => 'Safety Gate Cam',
            'ip_address' => '127.0.0.1',
            'is_active' => true,
        ]);

        // Register temporary test routes for Alert & PushVideo until M5 wires routes/api.php
        Route::post('/test-webhook/Alert', [HttpWebhookController::class, 'handleAlert']);
        Route::post('/test-webhook/PushVideo', [HttpWebhookController::class, 'handlePushVideo']);

        // 1. AI Behavioral Alert via /Subscribe/Snap
        $resAlert = $this->postJson('/Subscribe/Snap', [
            'operator' => 'ClothHelmetSnapPush',
            'info' => [
                'DeviceID' => 'CAM-HTTP-ALERT',
                'Helmet' => 1,
                'ReflectiveVest' => 0,
                'CreateTime' => '2026-12-21T10:00:00',
            ],
            'Pic' => 'data:image/jpeg;base64,' . base64_encode('ppe-violation'),
        ], ['REMOTE_ADDR' => '127.0.0.1']);
        $resAlert->assertStatus(200);

        $this->assertDatabaseHas('device_alerts', [
            'device_id' => 'CAM-HTTP-ALERT',
            'operator' => 'ClothHelmetSnapPush',
            'alert_type' => 'PPE_VIOLATION',
        ]);

        // 2. /Subscribe/Alert endpoint
        $resDirectAlert = $this->postJson('/test-webhook/Alert', [
            'operator' => 'SafetyRidePush',
            'info' => [
                'DeviceID' => 'CAM-HTTP-ALERT',
                'SnapID' => 7788,
                'CreateTime' => '2026-12-21T10:05:00',
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1']);
        $resDirectAlert->assertStatus(200);
        $this->assertDatabaseHas('device_alerts', [
            'device_id' => 'CAM-HTTP-ALERT',
            'operator' => 'SafetyRidePush',
            'alert_type' => 'SAFETY_RIDE',
        ]);

        // 3. /Subscribe/PushVideo multipart MP4
        $videoFile = UploadedFile::fake()->create('clip.mp4', 120, 'video/mp4');
        $resVideo = $this->post('/test-webhook/PushVideo', [
            'DeviceID' => 'CAM-HTTP-ALERT',
            'ID' => 1005,
            'StartTime' => '2026-12-21T10:06:00',
            'EndTime' => '2026-12-21T10:06:05',
            'file' => $videoFile,
        ], ['REMOTE_ADDR' => '127.0.0.1']);
        $resVideo->assertStatus(200);
        $this->assertDatabaseHas('device_alerts', [
            'device_id' => 'CAM-HTTP-ALERT',
            'operator' => 'PushVideo',
            'alert_type' => 'VIDEO_CLIP',
        ]);

        // 4. Verify queue offload when async queue is faked
        Queue::fake([ProcessTelemetryPacketJob::class]);
        $this->postJson('/Subscribe/Verify', [
            'operator' => 'VerifyPush',
            'info' => ['DeviceID' => 'CAM-HTTP-ALERT', 'RecordID' => 99123, 'VerifyStatus' => 1],
            'SanpPic' => 'data:image/jpeg;base64,' . base64_encode('queued-pic'),
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertStatus(200);

        Queue::assertPushed(ProcessTelemetryPacketJob::class, function ($job) {
            return $job->queue === 'camera-telemetry'
                && !empty($job->payload['snap_pic_base64']);
        });
    }

    public function test_device_audit_paginates_and_populates_subscribe_and_flow_count(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-AUDIT-MULTI',
            'name' => 'Multi Page Audit Cam',
            'ip_address' => '192.168.1.70',
            'is_active' => true,
        ]);

        $page1 = ['Result' => 'ok', 'totalPersonNum' => 120];
        for ($i = 0; $i < 100; $i++) {
            $page1["Personinfo_{$i}"] = ['CustomizeID' => 1000 + $i, 'Name' => "User {$i}"];
        }
        $page2 = ['Result' => 'ok', 'totalPersonNum' => 120];
        for ($i = 0; $i < 20; $i++) {
            $page2["Personinfo_{$i}"] = ['CustomizeID' => 1100 + $i, 'Name' => "User " . (100 + $i)];
        }

        $callIndex = 0;
        FakeCameraGateway::fake([
            'SearchPersonList' => function () use (&$callIndex, $page1, $page2) {
                $callIndex++;
                return [
                    'success' => true,
                    'code' => 200,
                    'data' => [
                        'operator' => 'SearchPersonList-Ack',
                        'code' => 200,
                        'info' => $callIndex === 1 ? $page1 : $page2,
                    ],
                ];
            },
            'GetMQTTconfig' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['SubscribeAddr' => 'https://hub.example.com', 'BeatInterval' => 30, 'Topics' => ['Snap']]],
            ],
            'GetCount' => [
                'success' => true,
                'code' => 200,
                'data' => ['info' => ['TotalCount' => 42, 'InCount' => 25, 'OutCount' => 17]],
            ],
        ]);

        $res = $this->getJson("/api/devices/{$device->id}/audit?fresh=1");
        $res->assertOk()
            ->assertJsonPath('realtime_hardware.subscribe_info.SubscribeAddr', 'https://hub.example.com')
            ->assertJsonPath('realtime_hardware.flow_count.TotalCount', 42);

        $this->assertCount(120, $res->json('face_audit.camera_personnel'));
    }

    public function test_manual_push_iso_timestamps_set_sys_param_and_firmware_upgrade(): void
    {
        $fake = FakeCameraGateway::fake();

        $device = Device::create([
            'device_id' => 'CAM-OPS-01',
            'name' => 'Ops Cam',
            'ip_address' => '192.168.1.71',
            'is_active' => true,
        ]);

        $this->postJson("/api/devices/{$device->id}/manual-push-records", [
            'time_s' => '2026-09-16 08:30:00',
            'time_e' => '2026-09-17 18:45:00',
            'subscribe_addr' => 'https://hub.example.com',
        ])->assertOk();

        $fake->assertDispatched('ManualPushRecords', function ($d, $info) {
            return $info['TimeS'] === '2026-09-16T08:30:00'
                && $info['TimeE'] === '2026-09-17T18:45:00'
                && $info['SubscribeAddr'] === 'https://hub.example.com';
        });
        $fake->assertDispatched('Subscribe');

        $this->postJson("/api/devices/{$device->id}/sys-param", [
            'Name' => 'Renamed Cam',
            'Volume' => 75,
        ])->assertOk();

        $fake->assertDispatched('SetSysParam', function ($d, $info) {
            return $info['Name'] === 'Renamed Cam' && $info['Volume'] === 75;
        });
        $fake->assertNotDispatched('UpSysParam');

        $this->postJson("/api/devices/{$device->id}/upgrade", [
            'name' => 'fw_v3.udx',
            'path' => 'https://cdn.example.com/fw_v3.udx',
            'upgrade_type' => 1,
        ])->assertOk();

        $fake->assertDispatched('Upgrade', function ($d, $info) {
            return $info['Name'] === 'fw_v3.udx' && $info['Path'] === 'https://cdn.example.com/fw_v3.udx';
        });
    }

    public function test_import_personnel_no_static_leak_and_async_status_endpoint(): void
    {
        Queue::fake([ImportCameraPersonnelJob::class]);
        Event::fake([ImportPersonnelCompleted::class]);

        $device = Device::create([
            'device_id' => 'CAM-IMP-STAT',
            'name' => 'Import Cam',
            'ip_address' => '192.168.1.72',
            'is_active' => true,
        ]);

        // 1. Sync mode runs directly without dispatching job
        FakeCameraGateway::fake([
            'SearchPersonList' => [
                'success' => true,
                'code' => 200,
                'data' => [
                    'info' => [
                        'Personinfo_0' => ['CustomizeID' => 6601, 'Name' => 'Sync Person'],
                    ],
                ],
            ],
        ]);

        $this->postJson("/api/devices/{$device->id}/import-personnel?sync=1")->assertOk()
            ->assertJsonPath('imported_count', 1);
        Queue::assertNothingPushed();

        // 2. Async mode queues job and writes Cache token status
        $asyncRes = $this->postJson("/api/devices/{$device->id}/import-personnel", ['async' => true]);
        $asyncRes->assertStatus(202);
        $token = $asyncRes->json('task_token');
        $this->assertNotEmpty($token);

        Route::get('/test-devices/{device}/import-personnel/{taskToken}', [DeviceImportController::class, 'importPersonnelStatus'])
            ->middleware(\Illuminate\Routing\Middleware\SubstituteBindings::class);
        $this->getJson("/test-devices/{$device->id}/import-personnel/{$token}")
            ->assertOk()
            ->assertJsonPath('status', 'QUEUED');

        $job = new ImportCameraPersonnelJob($device, $this->authenticatedUser->id, $token);
        $job->handle(app(CameraService::class));

        $this->getJson("/test-devices/{$device->id}/import-personnel/{$token}")
            ->assertOk()
            ->assertJsonPath('status', 'COMPLETED');
        Event::assertDispatched(ImportPersonnelCompleted::class);
    }

    public function test_reap_expired_device_commands_job_expires_stale_mqtt_commands_only(): void
    {
        Event::fake([DeviceCommandCompleted::class]);

        $device = Device::create([
            'device_id' => 'CAM-REAP-01',
            'name' => 'Reaper Cam',
            'ip_address' => '192.168.1.73',
            'is_active' => true,
        ]);

        $staleMqtt = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'CMD-STALE-1',
            'operator' => 'RebootDevice',
            'transport' => 'mqtt',
            'status' => 'pending',
            'dispatched_at' => now()->subMinutes(5),
        ]);

        $freshMqtt = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'CMD-FRESH-1',
            'operator' => 'RebootDevice',
            'transport' => 'mqtt',
            'status' => 'pending',
            'dispatched_at' => now()->subSeconds(30),
        ]);

        $wanPending = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'WAN-PENDING-1',
            'task_id' => 10,
            'operator' => 'AddPersons',
            'transport' => 'wan_reverse_poll',
            'status' => 'pending',
            'dispatched_at' => now()->subMinutes(5),
        ]);

        $reaped = (new ReapExpiredDeviceCommandsJob())->handle();
        $this->assertEquals(1, $reaped);

        $this->assertEquals('failed', $staleMqtt->fresh()->status);
        $this->assertEquals('Command acknowledgment timed out.', $staleMqtt->fresh()->error_message);
        $this->assertEquals('pending', $freshMqtt->fresh()->status);
        $this->assertEquals('pending', $wanPending->fresh()->status);

        Event::assertDispatchedTimes(DeviceCommandCompleted::class, 1);
    }

    public function test_stream_credentials_endpoint_and_csp_dynamic_device_origins(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-STREAM-01',
            'name' => 'Stream Cam',
            'scheme' => 'http',
            'ip_address' => '10.20.30.40',
            'port' => 8080,
            'username' => 'camadmin',
            'password' => 'SuperSecretStream99!',
            'is_active' => true,
        ]);

        // List & show endpoints MUST keep password hidden
        $listRes = $this->getJson('/api/devices')->assertOk();
        $listed = collect($listRes->json())->firstWhere('device_id', 'CAM-STREAM-01');
        $this->assertArrayNotHasKey('password', $listed);

        $showRes = $this->getJson("/api/devices/{$device->id}")->assertOk();
        $this->assertArrayNotHasKey('password', $showRes->json());

        // Stream credentials endpoint returns decrypted password exclusively for preview
        Route::get('/test-devices/{device}/stream-credentials', [DeviceCommandController::class, 'streamCredentials'])
            ->middleware(\Illuminate\Routing\Middleware\SubstituteBindings::class);
        $this->getJson("/test-devices/{$device->id}/stream-credentials")
            ->assertOk()
            ->assertJsonPath('username', 'camadmin')
            ->assertJsonPath('password', 'SuperSecretStream99!')
            ->assertJsonPath('ws_scheme', 'ws')
            ->assertJsonPath('host', '10.20.30.40');

        // SecurityHeaders production CSP includes specific active device ws/wss origins, never bare ws:/wss:
        app()->detectEnvironment(fn () => 'production');
        $cspRes = $this->get('/');
        $csp = $cspRes->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('ws://10.20.30.40:8080', $csp);
        $this->assertStringContainsString('wss://10.20.30.40:8080', $csp);
        $this->assertDoesNotMatchRegularExpression('/\bws:\s/', $csp);
        $this->assertDoesNotMatchRegularExpression('/\bwss:\s/', $csp);
    }

    public function test_bulk_sync_parses_add_err_info_and_marks_campaign_partial_and_prefers_pic_uri(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-BULK-PARTIAL',
            'name' => 'Bulk Cam',
            'ip_address' => '192.168.1.74',
            'is_active' => true,
        ]);

        $p1 = Personnel::create([
            'customize_id' => 4101,
            'name' => 'Good Person',
            'person_type' => 0,
            'photo_path' => 'personnel/2026/12/good.jpg',
            'photo_base64' => 'data:image/jpeg;base64,' . base64_encode('big-blob'),
        ]);
        $p2 = Personnel::create([
            'customize_id' => 4102,
            'name' => 'Bad Face Person',
            'person_type' => 0,
        ]);

        // MqttCameraGateway::buildPersonnelInfo prefers picURI when photo_path produces valid HTTP URL
        $gateway = new MqttCameraGateway();
        $built = $gateway->buildPersonnelInfo($p1);
        $this->assertArrayHasKey('picURI', $built);
        $this->assertArrayNotHasKey('pic', $built);

        FakeCameraGateway::fake([
            'AddPersons' => [
                'success' => true,
                'code' => 200,
                'data' => [
                    'operator' => 'AddPersons-Ack',
                    'code' => 200,
                    'info' => [
                        'AddErrInfo' => [
                            ['CustomizeID' => 4102, 'errcode' => '468', 'errordesc' => 'Face not valid'],
                        ],
                        'AddSucInfo' => [
                            ['CustomizeID' => 4101],
                        ],
                    ],
                ],
            ],
        ]);

        $campaign = BulkCampaign::create([
            'user_id' => $this->authenticatedUser->id,
            'campaign_type' => 'sync_personnel',
            'total_items' => 2,
            'processed_items' => 0,
            'failed_items' => 0,
            'status' => 'pending',
        ]);

        $job = new BulkPersonnelSyncJob([$p1->id, $p2->id], $campaign->id, 'sync', $device->id);
        $job->handle(app(\App\Services\CameraMqttService::class), app(AccessControlService::class));

        $campaign->refresh();
        $this->assertEquals('partial', $campaign->status);
        $this->assertEquals(1, $campaign->processed_items);
        $this->assertEquals(1, $campaign->failed_items);

        $this->assertDatabaseHas('sync_tasks', [
            'device_id' => 'CAM-BULK-PARTIAL',
            'personnel_id' => $p1->id,
            'status' => 'COMPLETED',
        ]);
        $this->assertDatabaseHas('sync_tasks', [
            'device_id' => 'CAM-BULK-PARTIAL',
            'personnel_id' => $p2->id,
            'status' => 'FAILED',
        ]);
    }

    public function test_personnel_delete_preserves_sync_tasks_and_payload_snapshot(): void
    {
        Queue::fake([\App\Jobs\SyncPersonnelJob::class]);

        $device = Device::create([
            'device_id' => 'CAM-PERS-DEL',
            'name' => 'Snapshot Cam',
            'ip_address' => '192.168.1.75',
            'is_active' => true,
        ]);

        $person = Personnel::create([
            'customize_id' => 5201,
            'name' => 'Deleted Snapshot User',
            'person_type' => 0,
        ]);

        $task = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
            'attempts' => 1,
        ]);

        $person->delete();

        $task->refresh();
        $this->assertNull($task->personnel_id);
        $this->assertEquals('Deleted Snapshot User', $task->payload['person_name'] ?? null);
        $this->assertEquals(5201, $task->payload['customize_id'] ?? null);
    }

    public function test_access_group_update_and_destroy_dispatch_delete_revocations(): void
    {
        Queue::fake([SyncDevicePersonnelJob::class]);

        $device = Device::create([
            'device_id' => 'CAM-AG-REV',
            'name' => 'AG Cam',
            'ip_address' => '192.168.1.76',
            'is_active' => true,
        ]);
        $p1 = Personnel::create(['customize_id' => 6101, 'name' => 'P1', 'person_type' => 0]);
        $p2 = Personnel::create(['customize_id' => 6102, 'name' => 'P2', 'person_type' => 0]);

        $group = AccessGroup::create([
            'name' => 'Zone A',
            'code' => 'ZA-REV',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);
        $group->personnel()->attach([$p1->id, $p2->id]);

        // Remove p2 via update -> dispatches DELETE for p2
        $this->putJson("/api/access-groups/{$group->id}", [
            'personnel_ids' => [$p1->id],
        ])->assertOk();

        Queue::assertPushed(SyncDevicePersonnelJob::class, function ($job) use ($device, $p2) {
            return $job->deviceId === $device->id && $job->personnelId === $p2->id && $job->action === 'DELETE';
        });

        // Destroy group -> dispatches DELETE for remaining p1
        $this->deleteJson("/api/access-groups/{$group->id}")->assertOk();
        Queue::assertPushed(SyncDevicePersonnelJob::class, function ($job) use ($device, $p1) {
            return $job->deviceId === $device->id && $job->personnelId === $p1->id && $job->action === 'DELETE';
        });
    }

    public function test_personnel_all_true_and_prefix_search_and_device_pagination(): void
    {
        Personnel::create(['customize_id' => 7001, 'name' => 'Alpha Prefix', 'id_card' => 'ABC12345', 'person_type' => 0]);
        Personnel::create(['customize_id' => 7002, 'name' => 'Beta User', 'id_card' => 'XYZ99999', 'person_type' => 0]);

        $allRes = $this->getJson('/api/personnel?all=true')->assertOk();
        $this->assertCount(2, $allRes->json('data'));

        $searchRes = $this->getJson('/api/personnel?search=ABC123')->assertOk();
        $this->assertCount(1, $searchRes->json('data'));

        Device::create(['device_id' => 'DEV-PG-1', 'name' => 'Cam 1', 'ip_address' => '192.168.1.81', 'is_active' => true]);
        Device::create(['device_id' => 'DEV-PG-2', 'name' => 'Cam 2', 'ip_address' => '192.168.1.82', 'is_active' => true]);

        $paged = $this->getJson('/api/devices?page=1&per_page=1')->assertOk();
        $this->assertEquals(2, $paged->json('total'));
        $this->assertCount(1, $paged->json('data'));
    }

    public function test_wan_reverse_polling_v101_lifecycle_sec13_concurrency_and_sync_reconciliation(): void
    {
        config(['services.camera.webhook_secret' => null]);
        Event::fake([DeviceCommandCompleted::class]);

        Route::post('/crane/heartbeat/{deviceId}', [WanReversePollingController::class, 'heartbeat']);

        // 1. SEC-13: Unknown device staged inactive and receives operator: "none"
        $unknownRes = $this->postJson('/crane/heartbeat/1413724', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 1413724, 'Time' => '2026-12-21T10:00:00'],
            'data' => ['TaskId' => 0, 'StateCode' => 0, 'OperatorInfo' => ['operator' => 'none']],
        ], ['REMOTE_ADDR' => '127.0.0.1']);

        $unknownRes->assertOk()
            ->assertJsonPath('TaskId', 0)
            ->assertJsonPath('OperatorInfo.operator', 'none');

        $device = Device::where('device_id', '1413724')->firstOrFail();
        $this->assertFalse((bool) $device->is_active);
        $this->assertEquals('wan_http', $device->protocol_mode);

        // Activate device and sync a person via SyncDevicePersonnelJob
        $device->update(['is_active' => true]);

        // Prevent PersonnelObserver from auto-creating an extra duplicate command before our explicit job run
        $person = Personnel::withoutEvents(function () {
            return Personnel::create([
                'customize_id' => 8120,
                'person_uuid' => (string) \Illuminate\Support\Str::uuid(),
                'name' => 'John WAN',
                'person_type' => 0,
                'photo_path' => 'personnel/2026/12/john_wan.jpg',
            ]);
        });

        // Ensure job runs in wan_reverse_poll mode
        (new SyncDevicePersonnelJob($device->id, $person->id, 'ADD', $person->customize_id))
            ->handle(app(\App\Services\CameraMqttService::class));

        $cmd1 = DeviceCommand::where('device_id', $device->id)->where('transport', 'wan_reverse_poll')->firstOrFail();
        $this->assertEquals('pending', $cmd1->status);
        $taskId1 = $cmd1->task_id;

        // Also queue a second command to verify single in-flight concurrency rule
        $cmd2 = WanReversePollingController::enqueueCommand($device, 'DeletePerson', [
            'TotalNum' => 1,
            'CustomizeID' => [9999],
        ]);

        // 2. Idle heartbeat (StateCode: 0, TaskId: 0) -> pops cmd1
        $poll1 = $this->postJson('/crane/heartbeat/1413724', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 1413724],
            'data' => ['TaskId' => 0, 'StateCode' => 0, 'OperatorInfo' => ['operator' => 'none']],
        ], ['REMOTE_ADDR' => '127.0.0.1']);

        $poll1->assertOk()
            ->assertJsonPath('TaskId', $taskId1)
            ->assertJsonPath('OperatorInfo.operator', 'AddPersons')
            ->assertJsonPath('OperatorInfo.Personinfo_0.CustomizeID', 8120);
        $this->assertArrayHasKey('picURI', $poll1->json('OperatorInfo.Personinfo_0'));
        $this->assertEquals('dispatched', $cmd1->fresh()->status);

        // 3. In-flight heartbeat (StateCode: 1) -> marks executing and returns "none" (does NOT dispatch cmd2)
        $pollBusy = $this->postJson('/crane/heartbeat/1413724', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 1413724],
            'data' => [
                'TaskId' => $taskId1,
                'StateCode' => 1,
                'OperatorInfo' => ['operator' => 'AddPersons', 'ProgressText' => '0/1'],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1']);

        $pollBusy->assertOk()
            ->assertJsonPath('TaskId', 0)
            ->assertJsonPath('OperatorInfo.operator', 'none');
        $this->assertEquals('executing', $cmd1->fresh()->status);
        $this->assertEquals('0/1', $cmd1->fresh()->progress_text);
        $this->assertEquals('pending', $cmd2->fresh()->status);

        // 4. Completion heartbeat (StateCode: 0, SuccessCount: 1) -> reconciles cmd1 + SyncTask and pops cmd2
        $pollDone = $this->postJson('/crane/heartbeat/1413724', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 1413724],
            'data' => [
                'TaskId' => $taskId1,
                'StateCode' => 0,
                'OperatorInfo' => [
                    'operator' => 'AddPersons',
                    'SuccessCount' => 1,
                    'ProgressText' => '1/1',
                    'ErrCount' => 0,
                    'errorInfo' => [],
                    'SuccessInfo' => [['CustomizeID' => 8120]],
                ],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1']);

        $pollDone->assertOk()
            ->assertJsonPath('TaskId', $cmd2->task_id)
            ->assertJsonPath('OperatorInfo.operator', 'DeletePerson');

        $this->assertEquals('completed', $cmd1->fresh()->status);
        $this->assertDatabaseHas('sync_tasks', [
            'device_id' => '1413724',
            'personnel_id' => $person->id,
            'status' => 'COMPLETED',
        ]);
        Event::assertDispatched(DeviceCommandCompleted::class);
    }

    public function test_wired_api_routes_for_alert_push_video_import_status_and_stream_credentials(): void
    {
        config(['services.camera.webhook_secret' => null]);
        Queue::fake([ImportCameraPersonnelJob::class]);

        $device = Device::create([
            'device_id' => 'CAM-WIRED-01',
            'name' => 'Wired Route Cam',
            'scheme' => 'http',
            'ip_address' => '127.0.0.1',
            'port' => 8080,
            'username' => 'camuser',
            'password' => 'WiredSecret123!',
            'is_active' => true,
        ]);

        // 1. /api/Subscribe/Alert
        $this->postJson('/api/Subscribe/Alert', [
            'operator' => 'SafetyRidePush',
            'info' => [
                'DeviceID' => 'CAM-WIRED-01',
                'SnapID' => 8811,
                'CreateTime' => '2026-12-21T11:00:00',
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertDatabaseHas('device_alerts', [
            'device_id' => 'CAM-WIRED-01',
            'operator' => 'SafetyRidePush',
            'alert_type' => 'SAFETY_RIDE',
        ]);

        // 2. /api/Subscribe/PushVideo
        $videoFile = UploadedFile::fake()->create('wired-clip.mp4', 64, 'video/mp4');
        $this->post('/api/Subscribe/PushVideo', [
            'DeviceID' => 'CAM-WIRED-01',
            'ID' => 2005,
            'StartTime' => '2026-12-21T11:01:00',
            'EndTime' => '2026-12-21T11:01:05',
            'file' => $videoFile,
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertDatabaseHas('device_alerts', [
            'device_id' => 'CAM-WIRED-01',
            'operator' => 'PushVideo',
            'alert_type' => 'VIDEO_CLIP',
        ]);

        // 3. /api/devices/{device}/import-personnel/{taskToken}
        $asyncRes = $this->postJson("/api/devices/{$device->id}/import-personnel", ['async' => true])
            ->assertStatus(202);
        $token = $asyncRes->json('task_token');
        $this->assertNotEmpty($token);

        $this->getJson("/api/devices/{$device->id}/import-personnel/{$token}")
            ->assertOk()
            ->assertJsonPath('status', 'QUEUED');

        // 4. /api/devices/{device}/stream-credentials
        $this->getJson("/api/devices/{$device->id}/stream-credentials")
            ->assertOk()
            ->assertJsonPath('username', 'camuser')
            ->assertJsonPath('password', 'WiredSecret123!')
            ->assertJsonPath('ws_scheme', 'ws')
            ->assertJsonPath('host', '127.0.0.1');
    }

    public function test_mqtt_camera_gateway_does_not_reactivate_admin_disabled_device(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-DISABLED-GW',
            'name' => 'Admin Disabled Cam',
            'ip_address' => '192.168.1.91',
            'is_active' => false,
            'last_heartbeat_at' => null,
        ]);

        $mockMqtt = \Mockery::mock(MqttClient::class);
        $mockMqtt->shouldReceive('isConnected')->andReturn(true);
        $mockMqtt->shouldReceive('subscribe')->once();
        $mockMqtt->shouldReceive('loopOnce')->andReturnNull();
        $mockMqtt->shouldReceive('unsubscribe')->once();
        $mockMqtt->shouldReceive('publish')->twice()->andReturnUsing(function () {
            Cache::put('mqtt_ack:CMD-SEC13-WAIT', [
                'operator' => 'GetDeviceInformation-Ack',
                'messageId' => 'CMD-SEC13-WAIT',
                'code' => 200,
                'info' => ['result' => 'ok'],
            ], 10);
        });

        $gateway = new class($mockMqtt) extends MqttCameraGateway {
            public function __construct(private MqttClient $mock)
            {
                parent::__construct();
            }

            protected function getSharedClient(bool $forceReconnect = false): MqttClient
            {
                return $this->mock;
            }
        };

        $waitRes = $gateway->publishCommandAndWait($device, 'GetDeviceInformation', [], ['messageId' => 'CMD-SEC13-WAIT'], 0.5, false);
        $this->assertTrue($waitRes['success']);

        $device->refresh();
        $this->assertFalse((bool) $device->is_active, 'publishCommandAndWait must not flip is_active back to true');
        $this->assertNotNull($device->last_heartbeat_at);

        $device->update(['last_heartbeat_at' => null]);

        $pubRes = $gateway->publishCommand($device, 'RebootDevice');
        $this->assertTrue($pubRes['success']);

        $device->refresh();
        $this->assertFalse((bool) $device->is_active, 'publishCommand must not flip is_active back to true');
        $this->assertNotNull($device->last_heartbeat_at);
    }

    public function test_security_headers_includes_reverb_public_host_and_handles_ipv6_device_origins(): void
    {
        app()->detectEnvironment(fn () => 'production');
        Config::set('broadcasting.connections.reverb.options.host', 'reverb.internal');
        Config::set('broadcasting.connections.reverb.options.public_host', 'ws.public.example.com');
        Config::set('broadcasting.connections.reverb.options.port', 6001);
        Config::set('broadcasting.connections.reverb.options.public_port', 8080);

        Device::create([
            'device_id' => 'CAM-IPV6-1',
            'name' => 'IPv6 Loopback Cam',
            'ip_address' => '[::1]',
            'port' => 8080,
            'is_active' => true,
        ]);
        Device::create([
            'device_id' => 'CAM-IPV6-2',
            'name' => 'IPv6 Global Cam',
            'ip_address' => '[2001:db8::1]',
            'is_active' => true,
        ]);
        Device::create([
            'device_id' => 'CAM-IPV6-3',
            'name' => 'IPv6 Inline Port Cam',
            'ip_address' => '[::1]:9090',
            'is_active' => true,
        ]);

        Cache::forget('csp_active_device_origins');

        $middleware = new SecurityHeaders();
        $request = Request::create('https://hub.example.com/', 'GET');
        $response = $middleware->handle($request, fn () => response('OK'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('ws://reverb.internal:6001', $csp);
        $this->assertStringContainsString('wss://reverb.internal:6001', $csp);
        $this->assertStringContainsString('ws://reverb.internal:8080', $csp);
        $this->assertStringContainsString('wss://reverb.internal:8080', $csp);
        $this->assertStringContainsString('ws://ws.public.example.com:6001', $csp);
        $this->assertStringContainsString('wss://ws.public.example.com:6001', $csp);
        $this->assertStringContainsString('ws://ws.public.example.com:8080', $csp);
        $this->assertStringContainsString('wss://ws.public.example.com:8080', $csp);

        $this->assertStringContainsString('ws://[::1]', $csp);
        $this->assertStringContainsString('wss://[::1]', $csp);
        $this->assertStringContainsString('ws://[::1]:8080', $csp);
        $this->assertStringContainsString('wss://[::1]:8080', $csp);
        $this->assertStringContainsString('ws://[2001:db8::1]', $csp);
        $this->assertStringContainsString('wss://[2001:db8::1]', $csp);
        $this->assertStringContainsString('ws://[::1]:9090', $csp);
        $this->assertStringContainsString('wss://[::1]:9090', $csp);

        $connectTokens = preg_split('/\s+/', $csp) ?: [];
        $this->assertNotContains('ws://[', $connectTokens);
        $this->assertNotContains('wss://[', $connectTokens);
        $this->assertNotContains('ws://[2001', $connectTokens);
        $this->assertNotContains('wss://[2001', $connectTokens);
    }

    public function test_wan_reverse_polling_handles_scalar_success_info_nonzero_error_info_with_zero_err_count_and_visitor_sync_outcome(): void
    {
        config(['services.camera.webhook_secret' => null]);
        Event::fake([DeviceCommandCompleted::class]);
        Route::post('/crane/heartbeat/{deviceId}', [WanReversePollingController::class, 'heartbeat']);

        $device = Device::create([
            'device_id' => 'CAM-WAN-RECON',
            'name' => 'WAN Reconcile Cam',
            'scheme' => 'wan_http',
            'protocol_mode' => 'wan_http',
            'ip_address' => '127.0.0.1',
            'is_active' => true,
        ]);

        // 1. Batch command: ErrCount = 0 with non-empty errorInfo and scalar SuccessInfo [5001]
        $p1 = Personnel::withoutEvents(fn () => Personnel::create(['customize_id' => 5001, 'person_uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Scalar Ok', 'person_type' => 0]));
        $p2 = Personnel::withoutEvents(fn () => Personnel::create(['customize_id' => 5002, 'person_uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Error Item', 'person_type' => 0]));

        $t1 = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p1->id,
            'action' => 'ADD',
            'status' => 'PROCESSING',
            'attempts' => 1,
            'payload' => ['customize_id' => 5001],
        ]);
        $t2 = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p2->id,
            'action' => 'ADD',
            'status' => 'PROCESSING',
            'attempts' => 1,
            'payload' => ['customize_id' => 5002],
        ]);

        $batchCmd = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'WAN-BATCH-ERR0',
            'task_id' => 201,
            'operator' => 'AddPersons',
            'transport' => 'wan_reverse_poll',
            'status' => 'dispatched',
            'payload' => ['sync_task_ids' => [$t1->id, $t2->id]],
            'dispatched_at' => now(),
        ]);

        $this->postJson('/crane/heartbeat/CAM-WAN-RECON', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 'CAM-WAN-RECON'],
            'data' => [
                'TaskId' => 201,
                'StateCode' => 0,
                'OperatorInfo' => [
                    'operator' => 'AddPersons',
                    'SuccessCount' => 1,
                    'ErrCount' => 0,
                    'SuccessInfo' => [5001],
                    'errorInfo' => [
                        ['CustomizeID' => 5002, 'errcode' => '468', 'errordesc' => 'Face invalid'],
                    ],
                ],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertEquals('partial', $batchCmd->fresh()->status);
        $this->assertEquals('COMPLETED', $t1->fresh()->status);
        $this->assertEquals('FAILED', $t2->fresh()->status);
        $this->assertStringContainsString('Code 468: Face invalid', (string) $t2->fresh()->error_message);

        // 2. Single command with ErrCount = 0, SuccessCount = 0, non-empty errorInfo -> marked failed
        $failTask = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $p2->id,
            'action' => 'ADD',
            'status' => 'PROCESSING',
            'attempts' => 1,
            'payload' => ['customize_id' => 5002],
        ]);
        $failCmd = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'WAN-FAIL-ERR0',
            'task_id' => 202,
            'operator' => 'AddPersons',
            'transport' => 'wan_reverse_poll',
            'status' => 'dispatched',
            'payload' => ['sync_task_ids' => [$failTask->id]],
            'dispatched_at' => now(),
        ]);

        $this->postJson('/crane/heartbeat/CAM-WAN-RECON', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 'CAM-WAN-RECON'],
            'data' => [
                'TaskId' => 202,
                'StateCode' => 0,
                'OperatorInfo' => [
                    'operator' => 'AddPersons',
                    'SuccessCount' => 0,
                    'ErrCount' => 0,
                    'SuccessInfo' => [],
                    'errorInfo' => [
                        ['CustomizeID' => 5002, 'errcode' => '500', 'errordesc' => 'Decode failed'],
                    ],
                ],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertEquals('failed', $failCmd->fresh()->status);
        $this->assertEquals('FAILED', $failTask->fresh()->status);

        // 3. Visitor check-in & check-out SyncTask outcome propagation via wan_reverse_poll
        $visitor = Visitor::create([
            'first_name' => 'WAN',
            'last_name' => 'Guest',
            'phone' => '09170001111',
        ]);
        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'purpose' => 'Meeting',
            'status' => 'checked_in',
            'expected_arrival' => now(),
            'check_in_time' => now(),
            'sync_status' => Visit::SYNC_PENDING,
        ]);
        $visitorCustomId = 900000 + $visit->id;
        $visitorPersonnel = Personnel::withoutEvents(fn () => Personnel::create([
            'customize_id' => $visitorCustomId,
            'person_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'WAN Guest',
            'person_type' => 0,
            'temp_valid' => 1,
        ]));
        $visit->update(['personnel_id' => $visitorPersonnel->id]);

        $visitAddTask = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $visitorPersonnel->id,
            'action' => 'ADD',
            'status' => 'PROCESSING',
            'attempts' => 1,
            'payload' => ['customize_id' => $visitorCustomId],
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'WAN-VISITOR-ADD',
            'task_id' => 203,
            'operator' => 'AddPersons',
            'transport' => 'wan_reverse_poll',
            'status' => 'dispatched',
            'payload' => ['sync_task_ids' => [$visitAddTask->id]],
            'dispatched_at' => now(),
        ]);

        $this->postJson('/crane/heartbeat/CAM-WAN-RECON', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 'CAM-WAN-RECON'],
            'data' => [
                'TaskId' => 203,
                'StateCode' => 0,
                'OperatorInfo' => [
                    'operator' => 'AddPersons',
                    'SuccessCount' => 1,
                    'ErrCount' => 0,
                    'SuccessInfo' => [$visitorCustomId],
                    'errorInfo' => [],
                ],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertEquals(Visit::SYNC_SYNCED, $visit->fresh()->sync_status);

        // Visitor check-out (DELETE)
        $visit->update([
            'status' => 'checked_out',
            'check_out_time' => now(),
            'sync_status' => Visit::SYNC_PENDING,
        ]);
        $visitDelTask = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $visitorPersonnel->id,
            'action' => 'DELETE',
            'status' => 'PROCESSING',
            'attempts' => 1,
            'payload' => ['customize_id' => $visitorCustomId],
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'WAN-VISITOR-DEL',
            'task_id' => 204,
            'operator' => 'DeletePerson',
            'transport' => 'wan_reverse_poll',
            'status' => 'dispatched',
            'payload' => ['sync_task_ids' => [$visitDelTask->id]],
            'dispatched_at' => now(),
        ]);

        $this->postJson('/crane/heartbeat/CAM-WAN-RECON', [
            'operator' => 'HeartBeat',
            'info' => ['DeviceID' => 'CAM-WAN-RECON'],
            'data' => [
                'TaskId' => 204,
                'StateCode' => 0,
                'OperatorInfo' => [
                    'operator' => 'DeletePerson',
                    'SuccessCount' => 1,
                    'ErrCount' => 0,
                    'SuccessInfo' => [$visitorCustomId],
                    'errorInfo' => [],
                ],
            ],
        ], ['REMOTE_ADDR' => '127.0.0.1'])->assertOk();

        $this->assertEquals(Visit::SYNC_REVOKED, $visit->fresh()->sync_status);
    }

    public function test_access_control_service_resolve_authorized_devices_batch_accepts_plain_support_collection(): void
    {
        $org = Organization::create([
            'name' => 'Batch Test Org',
            'code' => 'BATCH-ORG',
            'is_active' => true,
        ]);
        $dept = Department::create([
            'organization_id' => $org->id,
            'name' => 'Engineering',
            'code' => 'ENG-BATCH',
            'is_active' => true,
        ]);
        $device = Device::create([
            'device_id' => 'CAM-BATCH-DEPT',
            'name' => 'Eng Door',
            'ip_address' => '192.168.1.92',
            'is_active' => true,
        ]);
        $otherDevice = Device::create([
            'device_id' => 'CAM-BATCH-OTHER',
            'name' => 'Other Door',
            'ip_address' => '192.168.1.93',
            'is_active' => true,
        ]);

        $group = AccessGroup::create([
            'name' => 'Eng Zone',
            'code' => 'ENG-ZONE',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);
        $group->departments()->attach($dept->id);

        $person = Personnel::withoutEvents(fn () => Personnel::create([
            'customize_id' => 7701,
            'person_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Batch Engineer',
            'person_type' => 0,
        ]));
        Employee::create([
            'personnel_id' => $person->id,
            'organization_id' => $org->id,
            'department_id' => $dept->id,
            'employee_code' => 'EMP-BATCH-7701',
            'first_name' => 'Batch',
            'last_name' => 'Engineer',
        ]);

        // Plain Illuminate\Support\Collection (not Eloquent\Collection)
        $plainCollection = collect([$person]);
        $this->assertNotInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $plainCollection);

        $resolved = app(AccessControlService::class)->resolveAuthorizedDevicesBatch($plainCollection);

        $this->assertEquals([$device->id], $resolved['personnel_device_map'][$person->id]);
        $this->assertNotContains($otherDevice->id, $resolved['personnel_device_map'][$person->id]);
    }
}
