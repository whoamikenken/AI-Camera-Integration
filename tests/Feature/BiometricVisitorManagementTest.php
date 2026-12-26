<?php

namespace Tests\Feature;

use App\Events\DeviceAlertReceived;
use App\Events\VisitorCheckedIn;
use App\Events\VisitorDetected;
use App\Events\VisitorSyncUpdated;
use App\Jobs\DetectOverstayVisitorsJob;
use App\Jobs\ProcessAttendancePunchJob;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Jobs\SyncPersonnelJob;
use App\Models\AccessLog;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\Employee;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\ImageStorageService;
use App\Services\VisitorSyncService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BiometricVisitorManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Employee $hostEmployee;
    protected Device $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create();
        $role = Role::where('slug', 'super-admin')->first();
        $this->admin->roles()->attach($role->id);
        Sanctum::actingAs($this->admin, ['*']);

        $this->hostEmployee = Employee::create([
            'employee_code' => 'EMP-HOST-100',
            'first_name' => 'Elena',
            'last_name' => 'Vance',
            'work_email' => 'elena.vance@pinnacle.test',
            'employment_status' => 'active',
        ]);

        $this->device = Device::create([
            'device_id' => '1026230',
            'name' => 'Main Entrance Camera',
            'ip_address' => '192.168.1.50',
            'mqtt_topic' => 'mqtt/face/1026230',
            'is_active' => true,
            'last_heartbeat_at' => now(),
        ]);
    }

    public function test_express_check_in_new_visitor_with_photo_and_returning_visitor_reuse(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([VisitorCheckedIn::class]);
        Storage::fake('biometrics');

        $photo = UploadedFile::fake()->image('visitor_face.jpg', 480, 480);
        $expiresAt = now()->addHours(4)->toIso8601String();

        // 1. Express Check-In new visitor with uploaded face
        $resp = $this->post('/api/visits/express-check-in', [
            'first_name' => 'Bruce',
            'last_name' => 'Wayne',
            'company' => 'Wayne Enterprises',
            'phone' => '+639171234567',
            'email' => 'bruce@wayne.example',
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'badge_number' => 'V-901',
            'expires_at' => $expiresAt,
            'nda_signed' => true,
            'photo' => $photo,
        ], ['Accept' => 'application/json']);

        $resp->assertStatus(201);
        $visitId = $resp->json('data.id');
        $visitorId = $resp->json('data.visitor_id');

        $visitor = Visitor::findOrFail($visitorId);
        $visit = Visit::findOrFail($visitId);

        $this->assertNotEmpty($visitor->photo_path);
        $this->assertNotEmpty($visitor->photo_base64);
        $this->assertSame((string) (900000 + $visit->id), $visitor->camera_person_sn);
        $this->assertSame('checked_in', $visit->status);
        $this->assertSame(Visit::SYNC_PENDING, $visit->sync_status);
        $this->assertNotNull($visit->expires_at);

        // Single SyncPersonnelJob dispatched (no duplicate from PersonnelObserver!)
        Queue::assertPushed(SyncPersonnelJob::class, 1);
        Queue::assertPushed(SyncPersonnelJob::class, function ($job) use ($visit) {
            return $job->action === 'ADD' && $job->personnelId === $visit->personnel_id;
        });

        // Temporary Personnel record carries photo_base64 for camera MQTT EditPerson
        $tempPersonnel = Personnel::findOrFail($visit->personnel_id);
        $this->assertNotEmpty($tempPersonnel->photo_base64);
        $this->assertEquals(1, $tempPersonnel->temp_valid);

        // 2. Returning visitor lookup by phone
        $searchResp = $this->getJson('/api/visitors/search?q=09171234567');
        $searchResp->assertStatus(200);
        // Also search by name
        $searchByName = $this->getJson('/api/visitors/search?q=Wayne');
        $searchByName->assertStatus(200)
            ->assertJsonPath('data.0.id', $visitor->id)
            ->assertJsonPath('data.0.has_face_profile', true);

        // 3. Check out first visit -> retains Visitor profile & photo while revoking camera access
        $outResp = $this->putJson("/api/visits/{$visit->id}/check-out");
        $outResp->assertStatus(200);

        $visit->refresh();
        $visitor->refresh();
        $this->assertSame('checked_out', $visit->status);
        $this->assertNull($visit->personnel_id);
        $this->assertNotEmpty($visitor->photo_path);
        $this->assertNotEmpty($visitor->photo_base64);
        $this->assertNull(Personnel::find($tempPersonnel->id));

        Queue::assertPushed(SyncPersonnelJob::class, function ($job) use ($visit) {
            return $job->action === 'DELETE' && $job->customizeIdToDelete === (900000 + $visit->id);
        });

        // 4. Returning visitor checks in again WITHOUT re-uploading a photo
        $secondResp = $this->postJson('/api/visits/express-check-in', [
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'delivery',
            'badge_number' => 'V-902',
            'nda_signed' => true,
        ]);

        $secondResp->assertStatus(201);
        $secondVisit = Visit::findOrFail($secondResp->json('data.id'));
        $this->assertSame($visitor->id, $secondVisit->visitor_id);
        $this->assertEquals(2, $visitor->visits()->count());
        $secondTempPersonnel = Personnel::findOrFail($secondVisit->personnel_id);
        $this->assertNotEmpty($secondTempPersonnel->photo_base64);
    }

    public function test_promote_stranger_snap_to_biometric_visitor_check_in(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Storage::fake('biometrics');

        $fakeSnapFile = UploadedFile::fake()->image('snap.jpg', 300, 300);
        $stored = app(ImageStorageService::class)->storeFromBase64(
            'data:image/jpeg;base64,' . base64_encode($fakeSnapFile->getContent()),
            'strangers'
        );

        $snap = StrangerSnap::create([
            'device_id' => $this->device->device_id,
            'snap_id' => 777,
            'snap_pic_url' => $stored['path'],
            'captured_at' => now(),
        ]);

        $resp = $this->postJson('/api/visits/express-check-in', [
            'full_name' => 'Diana Prince',
            'company' => 'Themyscira Corp',
            'phone' => '09998887777',
            'purpose' => 'meeting',
            'source_stranger_snap_id' => $snap->id,
            'badge_number' => 'V-SNAP-01',
        ]);

        $resp->assertStatus(201);
        $visitor = Visitor::findOrFail($resp->json('data.visitor_id'));
        $this->assertSame('Diana', $visitor->first_name);
        $this->assertSame('Prince', $visitor->last_name);
        $this->assertSame($snap->id, $visitor->source_stranger_snap_id);
        $this->assertNotEmpty($visitor->photo_path);
        $this->assertNotEmpty($visitor->photo_base64);
    }

    public function test_sync_outbox_callback_retry_telemetry_linking_and_history(): void
    {
        Queue::fake([SyncPersonnelJob::class, ProcessAttendancePunchJob::class]);
        Event::fake([VisitorSyncUpdated::class, VisitorDetected::class]);

        $visitor = Visitor::create([
            'first_name' => 'Barry',
            'last_name' => 'Allen',
            'company' => 'STAR Labs',
            'phone' => '09170001111',
            'photo_base64' => 'data:image/jpeg;base64,' . base64_encode('fakejpg'),
        ]);

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'maintenance',
            'expected_arrival' => now(),
            'expires_at' => now()->addHours(3),
            'status' => 'expected',
        ]);

        $service = app(VisitorSyncService::class);
        $visit = $service->checkIn($visit, ['badge_number' => 'V-FLASH']);

        $task = SyncTask::create([
            'device_id' => $this->device->device_id,
            'personnel_id' => $visit->personnel_id,
            'action' => 'ADD',
            'status' => 'FAILED',
            'attempts' => 1,
            'error_message' => 'Camera error 464: get pic feature fail',
        ]);

        // 1. Failure callback updates sync_status = failed and retains check-in record
        $service->handleSyncTaskOutcome($task, 'ADD', false, 'Camera error 464: get pic feature fail', null, 900000 + $visit->id);
        $visit->refresh();
        $this->assertSame('checked_in', $visit->status);
        $this->assertSame(Visit::SYNC_FAILED, $visit->sync_status);
        $this->assertSame('Camera error 464: get pic feature fail', $visit->sync_error);
        Event::assertDispatched(VisitorSyncUpdated::class);

        // 2. Manual Retry endpoint re-queues via Sync Outbox
        $retryResp = $this->postJson("/api/visits/{$visit->id}/retry-sync");
        $retryResp->assertStatus(200);
        $this->assertSame(Visit::SYNC_PENDING, $visit->fresh()->sync_status);

        // 3. Success callback stores camera_person_sn and sets sync_status = synced
        $cId = 900000 + $visit->id;
        $service->handleSyncTaskOutcome(
            $task,
            'ADD',
            true,
            null,
            ['info' => ['customId' => (string) $cId, 'result' => 'ok']],
            $cId
        );
        $visit->refresh();
        $visitor->refresh();
        $this->assertSame(Visit::SYNC_SYNCED, $visit->sync_status);
        $this->assertNull($visit->sync_error);
        $this->assertNotNull($visit->synced_at);
        $this->assertSame((string) $cId, $visitor->camera_person_sn);

        // 4. Camera VerifyPush MQTT telemetry links access_log to visitor_id & visit_id and broadcasts VisitorDetected
        $job = new ProcessTelemetryPacketJob($this->device->device_id, 'VerifyPush', [
            'operator' => 'VerifyPush',
            'info' => [
                'facesluiceId' => $this->device->device_id,
                'customId' => (string) $cId,
                'persionName' => 'Barry Allen',
                'VerifyStatus' => 1,
                'similarity1' => 94.5,
                'time' => now()->toDateTimeString(),
            ],
        ]);
        $job->handle(app(ImageStorageService::class));

        $log = AccessLog::where('visit_id', $visit->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($visitor->id, $log->visitor_id);
        $this->assertSame($visit->id, $log->visit_id);
        Event::assertDispatched(VisitorDetected::class);
        Queue::assertNotPushed(ProcessAttendancePunchJob::class);

        // 5. History API returns visitor profile, visit list, and linked camera access scans
        $historyResp = $this->getJson("/api/visitors/{$visitor->id}/history");
        $historyResp->assertStatus(200)
            ->assertJsonPath('data.visitor.id', $visitor->id)
            ->assertJsonCount(1, 'data.visits')
            ->assertJsonCount(1, 'data.access_logs')
            ->assertJsonPath('data.access_logs.0.visit_id', $visit->id);
    }

    public function test_scheduled_overstay_job_flags_expired_visit_alerts_and_revokes_whitelist(): void
    {
        Queue::fake([SyncPersonnelJob::class]);
        Event::fake([DeviceAlertReceived::class, VisitorSyncUpdated::class]);

        $visitor = Visitor::create([
            'first_name' => 'Arthur',
            'last_name' => 'Curry',
            'company' => 'Atlantis Marine',
        ]);

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $this->hostEmployee->id,
            'purpose' => 'meeting',
            'badge_number' => 'V-OVER-01',
            'expected_arrival' => now()->subHours(5),
            'expected_departure' => now()->subMinutes(10),
            'expires_at' => now()->subMinutes(5),
            'check_in_time' => now()->subHours(5),
            'status' => 'checked_in',
            'sync_status' => Visit::SYNC_SYNCED,
        ]);

        $personnel = Personnel::create([
            'customize_id' => 900000 + $visit->id,
            'name' => 'Arthur Curry',
            'person_type' => 0,
            'temp_valid' => 1,
        ]);
        $visit->update(['personnel_id' => $personnel->id]);

        (new DetectOverstayVisitorsJob())->handle(app(VisitorSyncService::class));

        $visit->refresh();
        $this->assertSame('overstayed', $visit->status);
        $this->assertNotNull($visit->overstay_alerted_at);
        $this->assertNull($visit->personnel_id);

        $this->assertDatabaseHas('device_alerts', [
            'alert_type' => 'visitor_overstay',
            'device_id' => $this->device->device_id,
        ]);

        Event::assertDispatched(DeviceAlertReceived::class);
        Event::assertDispatched(VisitorSyncUpdated::class);
        Queue::assertPushed(SyncPersonnelJob::class, function ($job) use ($visit) {
            return $job->action === 'DELETE' && $job->customizeIdToDelete === (900000 + $visit->id);
        });
    }
}
