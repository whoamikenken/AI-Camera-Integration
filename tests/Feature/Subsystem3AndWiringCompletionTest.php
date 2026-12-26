<?php

namespace Tests\Feature;

use App\Events\VisitorCheckedIn;
use App\Events\VisitorCheckedOut;
use App\Events\VisitorDetected;
use App\Events\VisitorSyncUpdated;
use App\Jobs\DailyAttendanceFinalizerJob;
use App\Jobs\DetectOverstayVisitorsJob;
use App\Jobs\ExpireNoShowVisitsJob;
use App\Jobs\ProcessAttendancePunchJob;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Jobs\ReapExpiredDeviceCommandsJob;
use App\Jobs\SyncPersonnelJob;
use App\Models\Device;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\NotificationChannel;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\SyncTask;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\ImageStorageService;
use App\Services\SettingService;
use App\Services\VisitorSyncService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Subsystem3AndWiringCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $hostUser;
    protected Employee $hostEmployee;
    protected Device $entryDevice;
    protected Device $exitDevice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $org = Organization::first();

        $this->hostUser = User::factory()->create([
            'organization_id' => $org?->id,
            'is_active' => true,
        ]);
        $empRole = Role::where('slug', 'employee')->firstOrFail();
        $this->hostUser->syncRoles([$empRole->id]);

        $this->hostEmployee = Employee::create([
            'user_id' => $this->hostUser->id,
            'organization_id' => $org?->id,
            'employee_code' => 'EMP-HOST-901',
            'first_name' => 'Elena',
            'last_name' => 'Vance',
            'work_email' => $this->hostUser->email,
            'employment_status' => 'active',
        ]);

        $this->entryDevice = Device::create([
            'device_id' => 'CAM-ENTRY-01',
            'name' => 'Lobby Entry Camera',
            'ip_address' => '127.0.0.1',
            'mqtt_topic' => 'mqtt/face/CAM-ENTRY-01',
            'device_role' => 'entry',
            'is_active' => true,
            'last_heartbeat_at' => now(),
        ]);

        $this->exitDevice = Device::create([
            'device_id' => 'CAM-EXIT-01',
            'name' => 'Lobby Exit Camera',
            'ip_address' => '127.0.0.1',
            'mqtt_topic' => 'mqtt/face/CAM-EXIT-01',
            'device_role' => 'exit',
            'is_active' => true,
            'last_heartbeat_at' => now(),
        ]);

        Sanctum::actingAs($this->admin, ['*']);
    }

    public function test_express_check_in_coerces_string_boolean_nda_signed_and_notifies_roles(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([VisitorCheckedIn::class]);

        $respFalse = $this->postJson('/api/visits/express-check-in', [
            'first_name' => 'Clark',
            'last_name' => 'Kent',
            'company' => 'Daily Planet',
            'host_employee_id' => $this->hostEmployee->id,
            'nda_signed' => false,
        ]);

        $respFalse->assertStatus(201);
        $visit1 = Visit::findOrFail($respFalse->json('data.id'));
        $this->assertFalse($visit1->nda_signed);

        // Also test service directly with string "false" and "0"
        $service = app(VisitorSyncService::class);
        $visit2 = $service->expressCheckIn([
            'first_name' => 'Lois',
            'last_name' => 'Lane',
            'host_employee_id' => $this->hostEmployee->id,
            'nda_signed' => 'false',
        ]);
        $this->assertFalse($visit2->nda_signed);

        $visit3 = $service->expressCheckIn([
            'first_name' => 'Jimmy',
            'last_name' => 'Olsen',
            'nda_signed' => '0',
        ]);
        $this->assertFalse($visit3->nda_signed);

        // Express check-in emits role notification to admin/security/receptionist + host notification
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->hostUser->id,
        ]);
    }

    public function test_visitor_checked_in_and_out_events_include_nested_visitor_and_host_payloads(): void
    {
        $visitor = Visitor::create([
            'first_name' => 'Natasha',
            'last_name' => 'Romanoff',
            'company' => 'SHIELD',
            'camera_person_sn' => '900123',
        ]);

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'badge_number' => 'V-007',
            'check_in_time' => now(),
            'check_out_time' => now(),
            'status' => 'checked_in',
        ]);

        $inPayload = (new VisitorCheckedIn($visit))->broadcastWith();
        $this->assertSame($visitor->id, $inPayload['visitor']['id']);
        $this->assertSame('Natasha', $inPayload['visitor']['first_name']);
        $this->assertSame('Romanoff', $inPayload['visitor']['last_name']);
        $this->assertSame('SHIELD', $inPayload['visitor']['company']);
        $this->assertSame('900123', $inPayload['visitor']['camera_person_sn']);
        $this->assertSame($this->hostEmployee->id, $inPayload['host']['id']);
        $this->assertSame('Elena', $inPayload['host']['first_name']);
        $this->assertSame('Vance', $inPayload['host']['last_name']);

        $outPayload = (new VisitorCheckedOut($visit))->broadcastWith();
        $this->assertSame($visitor->id, $outPayload['visitor']['id']);
        $this->assertSame('Natasha', $outPayload['visitor']['first_name']);
        $this->assertSame($this->hostEmployee->id, $outPayload['host']['id']);
        $this->assertSame('Elena', $outPayload['host']['first_name']);
    }

    public function test_blocking_visitor_revokes_active_visits_and_checkout_rejects_invalid_status(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([VisitorSyncUpdated::class]);

        $visitor = Visitor::create([
            'first_name' => 'Lex',
            'last_name' => 'Luthor',
            'company' => 'LexCorp',
        ]);

        // Expected visit cannot be checked out (422)
        $expectedVisit = Visit::create([
            'visitor_id' => $visitor->id,
            'purpose' => 'meeting',
            'status' => 'expected',
            'expected_arrival' => now(),
        ]);

        $this->putJson("/api/visits/{$expectedVisit->id}/check-out")
            ->assertStatus(422)
            ->assertJsonFragment(['message' => "Cannot check out visit with status 'expected'."]);

        // Checked-in visit gets revoked & cancelled when visitor is blocked
        $personnel = Personnel::create([
            'customize_id' => 900000 + $expectedVisit->id,
            'name' => 'Lex Luthor',
            'person_type' => 0,
            'temp_valid' => 1,
        ]);

        $activeVisit = Visit::create([
            'visitor_id' => $visitor->id,
            'personnel_id' => $personnel->id,
            'purpose' => 'meeting',
            'status' => 'checked_in',
            'sync_status' => Visit::SYNC_SYNCED,
            'check_in_time' => now(),
            'expected_arrival' => now(),
        ]);

        $blockResp = $this->postJson("/api/visitors/{$visitor->id}/block", [
            'is_blocked' => true,
            'block_reason' => 'Restricted person',
        ]);

        $blockResp->assertOk();
        $activeVisit->refresh();
        $this->assertSame('cancelled', $activeVisit->status);
        $this->assertSame('Visitor added to security watchlist', $activeVisit->cancellation_reason);
        $this->assertNull($activeVisit->personnel_id);

        Event::assertDispatched(VisitorSyncUpdated::class);
        Queue::assertPushed(SyncPersonnelJob::class, function ($job) {
            return $job->action === 'DELETE';
        });
    }

    public function test_visitor_stats_aggregation_caching_and_invalidation(): void
    {
        Queue::fake([SyncPersonnelJob::class]);

        $visitor = Visitor::create([
            'first_name' => 'Barry',
            'last_name' => 'Allen',
        ]);

        $preRegResp = $this->postJson('/api/visits/pre-register', [
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'expected_arrival' => now()->toIso8601String(),
        ]);
        $preRegResp->assertStatus(201);
        $visitId = $preRegResp->json('data.id');

        // Host employee receives pre-registration notification
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->hostUser->id,
        ]);

        $stats1 = $this->getJson('/api/visits/stats')->assertOk()->json('stats');
        $this->assertSame(1, $stats1['expected_today']);
        $this->assertSame(0, $stats1['checked_in']);

        // Check in invalidates stats cache immediately
        $this->putJson("/api/visits/{$visitId}/check-in", [
            'badge_number' => 'V-101',
            'nda_signed' => true,
        ])->assertOk();

        $stats2 = $this->getJson('/api/visits/stats')->assertOk()->json('stats');
        $this->assertSame(0, $stats2['expected_today']);
        $this->assertSame(1, $stats2['checked_in']);
    }

    public function test_multi_camera_sync_outcome_aggregates_partial_and_synced_states(): void
    {
        Event::fake([VisitorSyncUpdated::class]);

        $visitor = Visitor::create(['first_name' => 'Tony', 'last_name' => 'Stark']);
        $personnel = Personnel::create([
            'customize_id' => 900777,
            'name' => 'Tony Stark',
            'person_type' => 0,
            'temp_valid' => 1,
        ]);
        $visit = Visit::create([
            'id' => 777,
            'visitor_id' => $visitor->id,
            'personnel_id' => $personnel->id,
            'purpose' => 'meeting',
            'status' => 'checked_in',
            'sync_status' => Visit::SYNC_PENDING,
        ]);

        $task1 = SyncTask::create([
            'device_id' => $this->entryDevice->device_id,
            'personnel_id' => $personnel->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
            'attempts' => 1,
        ]);
        $task2 = SyncTask::create([
            'device_id' => $this->exitDevice->device_id,
            'personnel_id' => $personnel->id,
            'action' => 'ADD',
            'status' => 'PENDING',
            'attempts' => 0,
        ]);

        $service = app(VisitorSyncService::class);

        // Device 1 completes while Device 2 is still PENDING -> remains pending
        $service->handleSyncTaskOutcome($task1, 'ADD', true, null, ['info' => ['customId' => '900777']], 900777);
        $this->assertSame(Visit::SYNC_PENDING, $visit->fresh()->sync_status);

        // Device 2 fails -> becomes partial
        $task2->update(['status' => 'FAILED', 'error_message' => 'Timeout']);
        $service->handleSyncTaskOutcome($task2, 'ADD', false, 'Timeout', null, 900777);
        $this->assertSame(Visit::SYNC_PARTIAL, $visit->fresh()->sync_status);

        // Device 2 succeeds on retry -> becomes synced
        $task2->update(['status' => 'COMPLETED', 'error_message' => null]);
        $service->handleSyncTaskOutcome($task2, 'ADD', true, null, ['info' => ['customId' => '900777']], 900777);
        $this->assertSame(Visit::SYNC_SYNCED, $visit->fresh()->sync_status);
    }

    public function test_telemetry_auto_check_in_exit_check_out_double_scan_guard_and_denied_notification(): void
    {
        Queue::fake([SyncPersonnelJob::class, ProcessAttendancePunchJob::class]);
        Event::fake([VisitorCheckedIn::class, VisitorCheckedOut::class, VisitorDetected::class]);

        $visitor = Visitor::create([
            'first_name' => 'Peter',
            'last_name' => 'Parker',
            'camera_person_sn' => '900555',
        ]);
        $visit = Visit::create([
            'id' => 555,
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'interview',
            'expected_arrival' => now(),
            'status' => 'expected',
        ]);

        // 1. Entry scan auto-checks in expected visit
        $entryTime = now()->subMinutes(10);
        (new ProcessTelemetryPacketJob($this->entryDevice->device_id, 'VerifyPush', [
            'operator' => 'VerifyPush',
            'info' => [
                'customId' => '900555',
                'persionName' => 'Peter Parker',
                'VerifyStatus' => 1,
                'similarity1' => 96.2,
                'time' => $entryTime->toDateTimeString(),
            ],
        ]))->handle(app(ImageStorageService::class));

        $visit->refresh();
        $this->assertSame('checked_in', $visit->status);
        $this->assertNotNull($visit->check_in_time);
        Event::assertDispatched(VisitorCheckedIn::class);
        Queue::assertNotPushed(ProcessAttendancePunchJob::class);

        // 2. Exit camera scan within 30 seconds does NOT check out (60s double-scan guard)
        (new ProcessTelemetryPacketJob($this->exitDevice->device_id, 'VerifyPush', [
            'operator' => 'VerifyPush',
            'info' => [
                'customId' => '900555',
                'persionName' => 'Peter Parker',
                'VerifyStatus' => 1,
                'similarity1' => 95.0,
                'time' => $entryTime->copy()->addSeconds(30)->toDateTimeString(),
            ],
        ]))->handle(app(ImageStorageService::class));

        $this->assertSame('checked_in', $visit->fresh()->status);

        // 3. Exit camera scan >= 60 seconds after check_in_time DOES auto-check out
        (new ProcessTelemetryPacketJob($this->exitDevice->device_id, 'VerifyPush', [
            'operator' => 'VerifyPush',
            'info' => [
                'customId' => '900555',
                'persionName' => 'Peter Parker',
                'VerifyStatus' => 1,
                'similarity1' => 95.4,
                'time' => $entryTime->copy()->addMinutes(5)->toDateTimeString(),
            ],
        ]))->handle(app(ImageStorageService::class));

        $this->assertSame('checked_out', $visit->fresh()->status);
        Event::assertDispatched(VisitorCheckedOut::class);

        // 4. Denied visitor scan emits throttled 'access' notification
        $beforeNotifCount = DB::table('notifications')->count();
        (new ProcessTelemetryPacketJob($this->entryDevice->device_id, 'VerifyPush', [
            'operator' => 'VerifyPush',
            'info' => [
                'customId' => '900555',
                'persionName' => 'Peter Parker',
                'VerifyStatus' => 2,
                'time' => now()->toDateTimeString(),
            ],
        ]))->handle(app(ImageStorageService::class));

        $this->assertGreaterThan($beforeNotifCount, DB::table('notifications')->count());
    }

    public function test_overstay_and_no_show_jobs_emit_notifications_and_broadcasts(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([VisitorSyncUpdated::class]);

        $visitor = Visitor::create(['first_name' => 'Bruce', 'last_name' => 'Banner']);
        $overstayVisit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'expected_arrival' => now()->subHours(4),
            'expires_at' => now()->subMinutes(10),
            'check_in_time' => now()->subHours(4),
            'status' => 'checked_in',
        ]);

        $noShowVisit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'delivery',
            'expected_arrival' => now()->subDays(2),
            'status' => 'expected',
        ]);

        (new DetectOverstayVisitorsJob())->handle(app(VisitorSyncService::class));
        (new ExpireNoShowVisitsJob())->handle(app(VisitorSyncService::class));

        $this->assertSame('overstayed', $overstayVisit->fresh()->status);
        $this->assertSame('no_show', $noShowVisit->fresh()->status);

        Event::assertDispatched(VisitorSyncUpdated::class, 2);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->hostUser->id,
        ]);
    }

    public function test_notification_channel_legacy_category_mapping(): void
    {
        $secChannel = new NotificationChannel([
            'is_active' => true,
            'min_level' => 'info',
            'categories' => ['security'],
        ]);

        $this->assertTrue($secChannel->matchesNotification('security', 'warning'));
        $this->assertTrue($secChannel->matchesNotification('alert', 'warning'));
        $this->assertTrue($secChannel->matchesNotification('access', 'critical'));
        $this->assertTrue($secChannel->matchesNotification('stranger', 'warning'));
        $this->assertFalse($secChannel->matchesNotification('leave', 'info'));

        $attChannel = new NotificationChannel([
            'is_active' => true,
            'min_level' => 'info',
            'categories' => ['attendance'],
        ]);
        $this->assertTrue($attChannel->matchesNotification('attendance', 'info'));
        $this->assertTrue($attChannel->matchesNotification('regularization', 'info'));
        $this->assertFalse($attChannel->matchesNotification('visitor', 'info'));
    }

    public function test_user_crud_and_auth_registration_password_reset_routes(): void
    {
        // 1. UserController CRUD
        $role = Role::where('slug', 'security')->firstOrFail();

        $createResp = $this->postJson('/api/users', [
            'name' => 'New Security Guard',
            'email' => 'guard@camera.hub',
            'password' => 'SecretPass123!',
            'roles' => [$role->id],
            'is_active' => true,
        ]);
        $createResp->assertStatus(201);
        $userId = $createResp->json('data.id');

        $this->getJson('/api/users')->assertOk()->assertJsonFragment(['email' => 'guard@camera.hub']);
        $this->getJson("/api/users/{$userId}")->assertOk()->assertJsonPath('data.email', 'guard@camera.hub');

        $this->putJson("/api/users/{$userId}", [
            'name' => 'Senior Security Guard',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.name', 'Senior Security Guard');

        // Self-deactivation and self-delete prevented
        $this->putJson("/api/users/{$this->admin->id}", ['is_active' => false])->assertStatus(422);
        $this->deleteJson("/api/users/{$this->admin->id}")->assertStatus(422);

        $this->deleteJson("/api/users/{$userId}")->assertOk();

        // 2. AuthController::register (403 when disabled, 201 when enabled)
        SettingService::set('auth.allow_self_registration', false, null, 'boolean');
        $this->postJson('/api/auth/register', [
            'name' => 'Self Reg User',
            'email' => 'selfreg@camera.hub',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(403);

        SettingService::set('auth.allow_self_registration', true, null, 'boolean');
        $this->postJson('/api/auth/register', [
            'name' => 'Self Reg User',
            'email' => 'selfreg@camera.hub',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(201)->assertJsonPath('user.email', 'selfreg@camera.hub');

        // 3. Forgot & Reset Password
        $this->postJson('/api/auth/forgot-password', ['email' => 'selfreg@camera.hub'])->assertOk();
        $plainToken = 'test-reset-token-12345';
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'selfreg@camera.hub'],
            ['token' => Hash::make($plainToken), 'created_at' => now()]
        );

        $this->postJson('/api/auth/reset-password', [
            'email' => 'selfreg@camera.hub',
            'token' => $plainToken,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $resetUser = User::where('email', 'selfreg@camera.hub')->firstOrFail();
        $this->assertTrue(Hash::check('NewPassword123!', $resetUser->password));
    }

    public function test_employee_self_service_leave_access_and_shared_routes_and_schedule(): void
    {
        $leaveType = LeaveType::create([
            'organization_id' => $this->hostEmployee->organization_id,
            'name' => 'Annual Leave',
            'code' => 'AL',
            'default_days_per_year' => 15,
            'is_paid' => true,
        ]);

        LeaveBalance::create([
            'employee_id' => $this->hostEmployee->id,
            'leave_type_id' => $leaveType->id,
            'year' => now()->year,
            'allocated' => 15,
            'used' => 0,
            'pending' => 0,
            'carried_over' => 0,
        ]);

        $otherEmployee = Employee::create([
            'organization_id' => $this->hostEmployee->organization_id,
            'employee_code' => 'EMP-OTHER-99',
            'first_name' => 'Other',
            'last_name' => 'Staff',
            'employment_status' => 'active',
        ]);

        LeaveRequest::create([
            'employee_id' => $this->hostEmployee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(2)->toDateString(),
            'total_days' => 1,
            'status' => 'pending',
        ]);

        $otherLeave = LeaveRequest::create([
            'employee_id' => $otherEmployee->id,
            'leave_type_id' => $leaveType->id,
            'start_date' => now()->addDays(3)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'total_days' => 1,
            'status' => 'pending',
        ]);

        // Employee self-service access gets 200 and only sees own requests/balances
        Sanctum::actingAs($this->hostUser, ['*']);
        $this->getJson('/api/leave-types')->assertOk();
        $balResp = $this->getJson('/api/leave-balances')->assertOk();
        $this->assertCount(1, $balResp->json('data'));
        $reqResp = $this->getJson('/api/leave-requests')->assertOk();
        $this->assertCount(1, $reqResp->json('data'));
        $this->assertSame($this->hostEmployee->id, $reqResp->json('data.0.employee_id'));

        // Cannot cancel another employee's leave
        $this->postJson("/api/leave-requests/{$otherLeave->id}/cancel")->assertStatus(403);

        // Admin checks shared wired routes
        Sanctum::actingAs($this->admin, ['*']);
        $this->getJson("/api/devices/{$this->entryDevice->id}/stream-credentials")
            ->assertOk()
            ->assertJsonPath('device_id', $this->entryDevice->device_id);
        $this->getJson('/api/reports/attendance/department')->assertOk();
        $this->postJson("/crane/heartbeat/{$this->entryDevice->device_id}", [
            'data' => ['TaskId' => 0, 'StateCode' => 0],
        ])->assertOk();

        // Schedule assertions for DailyAttendanceFinalizerJob & ReapExpiredDeviceCommandsJob
        $events = collect(app(Schedule::class)->events());
        $hasFinalizer = $events->contains(fn ($e) => str_contains((string) $e->description, DailyAttendanceFinalizerJob::class) && $e->expression === '55 23 * * *');
        $hasReaper = $events->contains(fn ($e) => str_contains((string) $e->description, ReapExpiredDeviceCommandsJob::class) && $e->expression === '* * * * *');
        $this->assertTrue($hasFinalizer, 'DailyAttendanceFinalizerJob must be scheduled daily at 23:55');
        $this->assertTrue($hasReaper, 'ReapExpiredDeviceCommandsJob must be scheduled every minute');
    }

    public function test_root_subscribe_alert_and_push_video_routes_are_wired(): void
    {
        Queue::fake([ProcessTelemetryPacketJob::class]);
        Event::fake([\App\Events\DeviceAlertReceived::class]);
        Storage::fake(config('filesystems.default', 'public'));

        // 1. Root POST /Subscribe/Alert
        $alertResp = $this->postJson('/Subscribe/Alert', [
            'operator' => 'ClothHelmetSnapPush',
            'info' => [
                'DeviceID' => $this->entryDevice->device_id,
                'SnapID' => 7001,
                'AlarmAction' => 'No Safety Helmet Detected',
                'CreateTime' => now()->toDateTimeString(),
            ],
        ]);
        $alertResp->assertOk()->assertJsonPath('code', 200);
        Queue::assertPushed(ProcessTelemetryPacketJob::class, function ($job) {
            return $job->deviceId === $this->entryDevice->device_id
                && $job->operator === 'ClothHelmetSnapPush';
        });

        // 2. Root POST /Subscribe/PushVideo
        $videoFile = UploadedFile::fake()->create('alert-clip.mp4', 128, 'video/mp4');
        $videoResp = $this->post('/Subscribe/PushVideo', [
            'DeviceID' => $this->entryDevice->device_id,
            'ID' => '9001',
            'StartTime' => now()->subSeconds(5)->toDateTimeString(),
            'EndTime' => now()->toDateTimeString(),
            'file' => $videoFile,
        ]);
        $videoResp->assertOk()->assertJsonPath('code', 200);
        $this->assertDatabaseHas('device_alerts', [
            'device_id' => $this->entryDevice->device_id,
            'alert_type' => 'VIDEO_CLIP',
            'operator' => 'PushVideo',
        ]);
    }

    public function test_http_nda_signed_string_boolean_coercion_on_express_and_standard_check_in(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([VisitorCheckedIn::class]);

        // Express check-in via HTTP with string 'false' and 'true'
        $expressFalse = $this->postJson('/api/visits/express-check-in', [
            'first_name' => 'Diana',
            'last_name' => 'Prince',
            'host_employee_id' => $this->hostEmployee->id,
            'nda_signed' => 'false',
        ]);
        $expressFalse->assertStatus(201);
        $this->assertFalse(Visit::findOrFail($expressFalse->json('data.id'))->nda_signed);

        $expressTrue = $this->postJson('/api/visits/express-check-in', [
            'first_name' => 'Arthur',
            'last_name' => 'Curry',
            'host_employee_id' => $this->hostEmployee->id,
            'nda_signed' => 'true',
        ]);
        $expressTrue->assertStatus(201);
        $this->assertTrue(Visit::findOrFail($expressTrue->json('data.id'))->nda_signed);

        // Invalid garbage string should still fail validation
        $this->postJson('/api/visits/express-check-in', [
            'first_name' => 'Invalid',
            'last_name' => 'Nda',
            'nda_signed' => 'not-a-boolean',
        ])->assertStatus(422);

        // Standard check-in via HTTP with string 'false' and 'true'
        $visitor = Visitor::create(['first_name' => 'Victor', 'last_name' => 'Stone']);
        $visitFalse = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'status' => 'expected',
            'expected_arrival' => now(),
        ]);

        $this->putJson("/api/visits/{$visitFalse->id}/check-in", [
            'badge_number' => 'V-201',
            'nda_signed' => 'false',
        ])->assertOk();
        $this->assertFalse($visitFalse->fresh()->nda_signed);

        $visitTrue = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'status' => 'expected',
            'expected_arrival' => now(),
        ]);

        $this->putJson("/api/visits/{$visitTrue->id}/check-in", [
            'badge_number' => 'V-202',
            'nda_signed' => 'true',
        ])->assertOk();
        $this->assertTrue($visitTrue->fresh()->nda_signed);

        $visitInvalid = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'status' => 'expected',
            'expected_arrival' => now(),
        ]);
        $this->putJson("/api/visits/{$visitInvalid->id}/check-in", [
            'nda_signed' => 'invalid-bool',
        ])->assertStatus(422);
    }

    public function test_multi_camera_delete_sync_outcome_aggregates_partial_and_revoked_when_personnel_deleted(): void
    {
        Event::fake([VisitorSyncUpdated::class]);

        $visitor = Visitor::create(['first_name' => 'Wanda', 'last_name' => 'Maximoff']);
        $visit = Visit::create([
            'id' => 888,
            'visitor_id' => $visitor->id,
            'personnel_id' => null, // Temporary Personnel already deleted during revokeVisitorFace()
            'purpose' => 'meeting',
            'status' => 'checked_out',
            'check_in_time' => now()->subHour(),
            'check_out_time' => now(),
            'sync_status' => Visit::SYNC_PENDING,
        ]);

        $customId = VisitorSyncService::VISITOR_CUSTOM_ID_OFFSET + $visit->id;

        $delTask1 = SyncTask::create([
            'device_id' => $this->entryDevice->device_id,
            'personnel_id' => null,
            'action' => 'DELETE',
            'status' => 'COMPLETED',
            'attempts' => 1,
            'payload' => ['customize_id' => $customId, 'person_name' => 'Wanda Maximoff'],
        ]);
        $delTask2 = SyncTask::create([
            'device_id' => $this->exitDevice->device_id,
            'personnel_id' => null,
            'action' => 'DELETE',
            'status' => 'PENDING',
            'attempts' => 1,
            'payload' => ['customize_id' => $customId, 'person_name' => 'Wanda Maximoff'],
        ]);

        $service = app(VisitorSyncService::class);

        // Device 1 completes while Device 2 is still PENDING -> remains pending
        $service->handleSyncTaskOutcome($delTask1, 'DELETE', true, null, null, $customId);
        $this->assertSame(Visit::SYNC_PENDING, $visit->fresh()->sync_status);

        // Device 2 fails -> becomes partial
        $delTask2->update(['status' => 'FAILED', 'error_message' => 'Device offline']);
        $service->handleSyncTaskOutcome($delTask2, 'DELETE', false, 'Device offline', null, $customId);
        $this->assertSame(Visit::SYNC_PARTIAL, $visit->fresh()->sync_status);

        // Device 2 retry succeeds -> becomes revoked
        $retryTask2 = SyncTask::create([
            'device_id' => $this->exitDevice->device_id,
            'personnel_id' => null,
            'action' => 'DELETE',
            'status' => 'COMPLETED',
            'attempts' => 1,
            'payload' => ['customize_id' => $customId, 'person_name' => 'Wanda Maximoff'],
        ]);
        $service->handleSyncTaskOutcome($retryTask2, 'DELETE', true, null, null, $customId);
        $freshVisit = $visit->fresh();
        $this->assertSame(Visit::SYNC_REVOKED, $freshVisit->sync_status);
        $this->assertNotNull($freshVisit->revoked_at);
    }
}
