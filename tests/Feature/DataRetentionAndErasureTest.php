<?php

namespace Tests\Feature;

use App\Jobs\SyncPersonnelJob;
use App\Models\AccessGroup;
use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\StrangerSnap;
use App\Models\SyncTask;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\SettingService;
use Database\Seeders\SettingsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DataRetentionAndErasureTest extends TestCase
{
    use RefreshDatabase;

    private function createDevice(string $deviceId = 'DEV-RET-001', ?int $orgId = null): Device
    {
        return Device::create([
            'organization_id' => $orgId,
            'device_id' => $deviceId,
            'name' => 'Retention Test Camera',
            'ip_address' => '192.168.10.50',
            'port' => 1883,
            'is_active' => true,
        ]);
    }

    public function test_retention_settings_are_seeded_with_defaults(): void
    {
        $this->seed(SettingsSeeder::class);

        $this->assertSame(30, SettingService::get('retention.stranger_snaps_days'));
        $this->assertSame(365, SettingService::get('retention.access_logs_days'));
        $this->assertSame(30, SettingService::get('retention.device_commands_days'));
        $this->assertSame(30, SettingService::get('retention.sync_tasks_days'));
        $this->assertSame(365, SettingService::get('retention.audit_logs_days'));

        $grouped = SettingService::getAllGrouped();
        $this->assertArrayHasKey('retention', $grouped);
        $keys = array_column($grouped['retention'], 'key');
        $this->assertContains('retention.stranger_snaps_days', $keys);
        $this->assertContains('retention.access_logs_days', $keys);
        $this->assertContains('retention.device_commands_days', $keys);
        $this->assertContains('retention.sync_tasks_days', $keys);
        $this->assertContains('retention.audit_logs_days', $keys);
    }

    public function test_biometric_consent_fields_can_be_stored_on_personnel_and_visitors(): void
    {
        $consentTime = now()->subHour()->startOfSecond();

        $person = Personnel::create([
            'name' => 'Consent Person',
            'person_type' => 0,
            'biometric_consent_at' => $consentTime,
            'biometric_consent_version' => 'v2.1-ph-dpa',
        ]);

        $this->assertNotNull($person->fresh()->biometric_consent_at);
        $this->assertSame('v2.1-ph-dpa', $person->fresh()->biometric_consent_version);

        $visitor = Visitor::create([
            'first_name' => 'Jane',
            'last_name' => 'Consent',
            'biometric_consent_at' => $consentTime,
            'biometric_consent_version' => 'v2.1-visitor',
        ]);

        $this->assertNotNull($visitor->fresh()->biometric_consent_at);
        $this->assertSame('v2.1-visitor', $visitor->fresh()->biometric_consent_version);
    }

    public function test_stranger_snap_and_access_log_mass_pruning_respects_retention_days_and_cleans_media(): void
    {
        Storage::fake('biometrics');
        Storage::fake('public');
        config(['filesystems.biometrics_disk' => 'biometrics']);

        $device = $this->createDevice('DEV-PRUNE-MEDIA');

        SettingService::set('retention.stranger_snaps_days', 15, null, 'integer');
        SettingService::set('retention.access_logs_days', 60, null, 'integer');

        Storage::disk('biometrics')->put('strangers/2026/01/old_snap.jpg', 'old-snap-bytes');
        Storage::disk('biometrics')->put('strangers/2026/01/old_scene.jpg', 'old-scene-bytes');
        Storage::disk('biometrics')->put('strangers/2026/12/new_snap.jpg', 'new-snap-bytes');

        Storage::disk('biometrics')->put('verification_snaps/2026/01/old_log.jpg', 'old-log-bytes');
        Storage::disk('biometrics')->put('verification_scenes/2026/01/old_log_scene.jpg', 'old-log-scene');
        Storage::disk('biometrics')->put('verification_snaps/2026/12/new_log.jpg', 'new-log-bytes');

        $oldSnap = StrangerSnap::create([
            'device_id' => $device->device_id,
            'snap_pic_url' => '/storage/strangers/2026/01/old_snap.jpg',
            'scene_pic_url' => '/storage/strangers/2026/01/old_scene.jpg',
            'captured_at' => now()->subDays(20),
            'created_at' => now()->subDays(20),
        ]);

        $recentSnap = StrangerSnap::create([
            'device_id' => $device->device_id,
            'snap_pic_url' => '/storage/strangers/2026/12/new_snap.jpg',
            'captured_at' => now()->subDays(5),
            'created_at' => now()->subDays(5),
        ]);

        $oldLog = AccessLog::create([
            'device_id' => $device->device_id,
            'person_name' => 'Old Log Person',
            'verify_status' => 1,
            'snap_pic_url' => '/storage/verification_snaps/2026/01/old_log.jpg',
            'scene_pic_url' => '/storage/verification_scenes/2026/01/old_log_scene.jpg',
            'captured_at' => now()->subDays(90),
            'created_at' => now()->subDays(90),
        ]);

        $recentLog = AccessLog::create([
            'device_id' => $device->device_id,
            'person_name' => 'Recent Log Person',
            'verify_status' => 1,
            'snap_pic_url' => '/storage/verification_snaps/2026/12/new_log.jpg',
            'captured_at' => now()->subDays(10),
            'created_at' => now()->subDays(10),
        ]);

        Artisan::call('model:prune', [
            '--model' => [StrangerSnap::class, AccessLog::class],
        ]);

        $this->assertDatabaseMissing('stranger_snaps', ['id' => $oldSnap->id]);
        $this->assertDatabaseHas('stranger_snaps', ['id' => $recentSnap->id]);
        Storage::disk('biometrics')->assertMissing('strangers/2026/01/old_snap.jpg');
        Storage::disk('biometrics')->assertMissing('strangers/2026/01/old_scene.jpg');
        Storage::disk('biometrics')->assertExists('strangers/2026/12/new_snap.jpg');

        $this->assertDatabaseMissing('access_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('access_logs', ['id' => $recentLog->id]);
        Storage::disk('biometrics')->assertMissing('verification_snaps/2026/01/old_log.jpg');
        Storage::disk('biometrics')->assertMissing('verification_scenes/2026/01/old_log_scene.jpg');
        Storage::disk('biometrics')->assertExists('verification_snaps/2026/12/new_log.jpg');
    }

    public function test_device_command_sync_task_and_audit_log_mass_pruning_respects_retention_days(): void
    {
        $device = $this->createDevice('DEV-PRUNE-OPS');
        $person = Personnel::create(['name' => 'Sync Subject', 'person_type' => 0]);

        SettingService::set('retention.device_commands_days', 10, null, 'integer');
        SettingService::set('retention.sync_tasks_days', 14, null, 'integer');
        SettingService::set('retention.audit_logs_days', 45, null, 'integer');

        $oldCmd = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'msg-old-1',
            'operator' => 'RebootDevice',
            'status' => 'completed',
        ]);
        $oldCmd->forceFill(['created_at' => now()->subDays(15)])->saveQuietly();

        $newCmd = DeviceCommand::create([
            'device_id' => $device->id,
            'message_id' => 'msg-new-1',
            'operator' => 'RebootDevice',
            'status' => 'completed',
        ]);

        $oldTask = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
        ]);
        $oldTask->forceFill(['created_at' => now()->subDays(20)])->saveQuietly();

        $newTask = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
        ]);

        $oldAudit = AuditLog::create([
            'action' => 'update',
            'description' => 'Old audit entry',
            'created_at' => now()->subDays(60),
        ]);

        $newAudit = AuditLog::create([
            'action' => 'update',
            'description' => 'Recent audit entry',
            'created_at' => now()->subDays(5),
        ]);

        Artisan::call('model:prune', [
            '--model' => [DeviceCommand::class, SyncTask::class, AuditLog::class],
        ]);

        $this->assertDatabaseMissing('device_commands', ['id' => $oldCmd->id]);
        $this->assertDatabaseHas('device_commands', ['id' => $newCmd->id]);

        $this->assertDatabaseMissing('sync_tasks', ['id' => $oldTask->id]);
        $this->assertDatabaseHas('sync_tasks', ['id' => $newTask->id]);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldAudit->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $newAudit->id]);

        // Setting retention days to 0 disables pruning
        SettingService::set('retention.audit_logs_days', 0, null, 'integer');
        $veryOldAudit = AuditLog::create([
            'action' => 'update',
            'description' => 'Should stay when pruning disabled',
            'created_at' => now()->subYears(5),
        ]);

        Artisan::call('model:prune', [
            '--model' => [AuditLog::class],
        ]);

        $this->assertDatabaseHas('audit_logs', ['id' => $veryOldAudit->id]);
    }

    public function test_model_prune_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events());
        $pruneEvent = $events->first(fn ($event) => str_contains((string) $event->command, 'model:prune'));

        $this->assertNotNull($pruneEvent, 'model:prune must be registered in routes/console.php');
        $this->assertSame('0 0 * * *', $pruneEvent->expression);
    }

    public function test_personnel_erase_biometrics_endpoint_anonymizes_pii_purges_media_and_dispatches_delete(): void
    {
        Storage::fake('biometrics');
        config(['filesystems.biometrics_disk' => 'biometrics']);
        Bus::fake([SyncPersonnelJob::class]);

        $device = $this->createDevice('DEV-ERASE-P');
        $group = AccessGroup::create(['name' => 'HQ Main Doors', 'code' => 'HQ-MAIN']);

        Storage::disk('biometrics')->put('personnel/2026/12/alice.jpg', 'alice-face-binary');
        Storage::disk('biometrics')->put('verification_snaps/2026/12/alice_scan.jpg', 'alice-scan-binary');

        $person = Personnel::create([
            'name' => 'Alice Sensitive',
            'person_type' => 0,
            'id_card' => 'ID-999888',
            'tel_num' => '+639171234567',
            'address' => '123 Secret St',
            'photo_path' => 'personnel/2026/12/alice.jpg',
            'photo_base64' => 'data:image/jpeg;base64,AAAA',
            'biometric_consent_at' => now()->subDays(10),
            'biometric_consent_version' => 'v1.0',
        ]);
        $person->accessGroups()->attach($group->id);

        $log = AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => $person->customize_id,
            'person_name' => 'Alice Sensitive',
            'verify_status' => 1,
            'snap_pic_url' => '/storage/verification_snaps/2026/12/alice_scan.jpg',
            'captured_at' => now()->subHour(),
            'created_at' => now()->subHour(),
        ]);

        $response = $this->postJson("/api/personnel/{$person->id}/erase-biometrics", [
            'reason' => 'GDPR Article 17 erasure request',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'erasure' => [
                        'subject_type' => 'personnel',
                        'subject_id' => $person->id,
                        'photos_purged' => 2,
                        'access_groups_detached' => 1,
                        'access_logs_anonymized' => 1,
                        'edge_sync_dispatched' => true,
                    ],
                ],
            ]);

        $fresh = $person->fresh();
        $this->assertSame("Erased Person #{$person->id}", $fresh->name);
        $this->assertNull($fresh->id_card);
        $this->assertNull($fresh->tel_num);
        $this->assertNull($fresh->address);
        $this->assertNull($fresh->getRawOriginal('photo_path'));
        $this->assertNull($fresh->getRawOriginal('photo_base64'));
        $this->assertNull($fresh->biometric_consent_at);
        $this->assertNull($fresh->biometric_consent_version);
        $this->assertSame(1, $fresh->person_type);
        $this->assertNotNull($fresh->revoked_at);
        $this->assertCount(0, $fresh->accessGroups);

        $freshLog = $log->fresh();
        $this->assertSame("Erased Person #{$person->id}", $freshLog->person_name);
        $this->assertNull($freshLog->getRawOriginal('snap_pic_url'));

        Storage::disk('biometrics')->assertMissing('personnel/2026/12/alice.jpg');
        Storage::disk('biometrics')->assertMissing('verification_snaps/2026/12/alice_scan.jpg');

        Bus::assertDispatched(SyncPersonnelJob::class, function (SyncPersonnelJob $job) use ($person) {
            return strtoupper($job->action) === 'DELETE'
                && (int) $job->customizeIdToDelete === (int) $person->customize_id;
        });

        $audit = AuditLog::where('action', 'erase_biometrics')
            ->where('auditable_type', Personnel::class)
            ->where('auditable_id', (string) $person->id)
            ->first();
        $this->assertNotNull($audit);
        $this->assertNull($audit->old_values);
    }

    public function test_visitor_erase_biometrics_endpoint_anonymizes_pii_purges_media_and_dispatches_delete(): void
    {
        Storage::fake('biometrics');
        config(['filesystems.biometrics_disk' => 'biometrics']);
        Bus::fake([SyncPersonnelJob::class]);

        $device = $this->createDevice('DEV-ERASE-V');
        Storage::disk('biometrics')->put('visitors/2026/12/bob.jpg', 'bob-face-binary');
        Storage::disk('biometrics')->put('verification_snaps/2026/12/bob_scan.jpg', 'bob-scan-binary');

        $visitor = Visitor::create([
            'first_name' => 'Bob',
            'last_name' => 'Visitor',
            'email' => 'bob@example.com',
            'phone' => '09170000001',
            'company' => 'Acme Corp',
            'id_type' => 'passport',
            'id_number' => 'P1234567',
            'photo_path' => 'visitors/2026/12/bob.jpg',
            'photo_base64' => 'data:image/jpeg;base64,BBBB',
            'camera_person_sn' => '900055',
            'biometric_consent_at' => now()->subDay(),
            'biometric_consent_version' => 'v1.0-visitor',
        ]);

        $tempPersonnel = Personnel::create([
            'customize_id' => 900055,
            'name' => 'Bob Visitor',
            'person_type' => 0,
        ]);

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'personnel_id' => $tempPersonnel->id,
            'purpose' => 'meeting',
            'status' => 'checked_in',
            'sync_status' => Visit::SYNC_SYNCED,
        ]);

        $log = AccessLog::create([
            'device_id' => $device->device_id,
            'visitor_id' => $visitor->id,
            'visit_id' => $visit->id,
            'person_name' => 'Bob Visitor',
            'verify_status' => 1,
            'snap_pic_url' => '/storage/verification_snaps/2026/12/bob_scan.jpg',
            'captured_at' => now()->subMinutes(10),
            'created_at' => now()->subMinutes(10),
        ]);

        $response = $this->postJson("/api/visitors/{$visitor->id}/erase-biometrics", [
            'reason' => 'Visitor privacy erasure request',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'erasure' => [
                        'subject_type' => 'visitor',
                        'subject_id' => $visitor->id,
                        'photos_purged' => 2,
                        'access_logs_anonymized' => 1,
                        'edge_sync_dispatched' => true,
                    ],
                ],
            ]);

        $freshVisitor = $visitor->fresh();
        $this->assertSame('Erased', $freshVisitor->first_name);
        $this->assertSame("Visitor #{$visitor->id}", $freshVisitor->last_name);
        $this->assertNull($freshVisitor->email);
        $this->assertNull($freshVisitor->phone);
        $this->assertNull($freshVisitor->company);
        $this->assertNull($freshVisitor->id_number);
        $this->assertNull($freshVisitor->getRawOriginal('photo_path'));
        $this->assertNull($freshVisitor->getRawOriginal('photo_base64'));
        $this->assertNull($freshVisitor->camera_person_sn);
        $this->assertNull($freshVisitor->biometric_consent_at);
        $this->assertNull($freshVisitor->biometric_consent_version);

        $this->assertDatabaseMissing('personnel', ['id' => $tempPersonnel->id]);
        $this->assertSame(Visit::SYNC_REVOKED, $visit->fresh()->sync_status);
        $this->assertNull($visit->fresh()->personnel_id);

        $this->assertSame("Erased Visitor #{$visitor->id}", $log->fresh()->person_name);
        $this->assertNull($log->fresh()->getRawOriginal('snap_pic_url'));

        Storage::disk('biometrics')->assertMissing('visitors/2026/12/bob.jpg');
        Storage::disk('biometrics')->assertMissing('verification_snaps/2026/12/bob_scan.jpg');

        Bus::assertDispatched(SyncPersonnelJob::class, function (SyncPersonnelJob $job) {
            return strtoupper($job->action) === 'DELETE'
                && (int) $job->customizeIdToDelete === 900055;
        });

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'erase_biometrics',
            'auditable_type' => Visitor::class,
            'auditable_id' => (string) $visitor->id,
        ]);
    }

    public function test_erase_biometrics_endpoints_enforce_permissions_and_tenant_isolation(): void
    {
        Bus::fake([SyncPersonnelJob::class]);

        $orgA = Organization::create(['name' => 'Org Alpha', 'code' => 'ORGA']);
        $orgB = Organization::create(['name' => 'Org Beta', 'code' => 'ORGB']);

        $permPersonnelDelete = Permission::firstOrCreate(['slug' => 'personnel.delete'], ['name' => 'Delete Personnel', 'group' => 'personnel']);
        $permVisitorsManage = Permission::firstOrCreate(['slug' => 'visitors.manage'], ['name' => 'Manage Visitors', 'group' => 'visitors']);

        $orgAdminRole = Role::firstOrCreate(['slug' => 'org-privacy-admin'], ['name' => 'Org Privacy Admin']);
        $orgAdminRole->permissions()->sync([$permPersonnelDelete->id, $permVisitorsManage->id]);

        $viewerRole = Role::firstOrCreate(['slug' => 'basic-viewer'], ['name' => 'Basic Viewer']);

        $orgAUser = User::factory()->create(['organization_id' => $orgA->id, 'is_active' => true]);
        $orgAUser->roles()->sync([$orgAdminRole->id]);

        $viewerUser = User::factory()->create(['organization_id' => $orgA->id, 'is_active' => true]);
        $viewerUser->roles()->sync([$viewerRole->id]);

        $orgBPerson = Personnel::create(['name' => 'Beta Person', 'person_type' => 0]);
        Employee::create([
            'organization_id' => $orgB->id,
            'personnel_id' => $orgBPerson->id,
            'employee_code' => 'EMP-BETA-01',
            'first_name' => 'Beta',
            'last_name' => 'Employee',
            'employment_type' => 'full-time',
            'employment_status' => 'active',
        ]);

        $orgAPerson = Personnel::create(['name' => 'Alpha Person', 'person_type' => 0]);
        Employee::create([
            'organization_id' => $orgA->id,
            'personnel_id' => $orgAPerson->id,
            'employee_code' => 'EMP-ALPHA-01',
            'first_name' => 'Alpha',
            'last_name' => 'Employee',
            'employment_type' => 'full-time',
            'employment_status' => 'active',
        ]);

        $orgBVisitor = Visitor::create([
            'organization_id' => $orgB->id,
            'first_name' => 'Beta',
            'last_name' => 'Guest',
        ]);

        $orgAVisitor = Visitor::create([
            'organization_id' => $orgA->id,
            'first_name' => 'Alpha',
            'last_name' => 'Guest',
        ]);

        // Unprivileged viewer denied on both endpoints
        Sanctum::actingAs($viewerUser, ['*']);
        $this->postJson("/api/personnel/{$orgAPerson->id}/erase-biometrics")->assertForbidden();
        $this->postJson("/api/visitors/{$orgAVisitor->id}/erase-biometrics")->assertForbidden();

        // Org A admin denied for Org B records
        Sanctum::actingAs($orgAUser, ['*']);
        $this->postJson("/api/personnel/{$orgBPerson->id}/erase-biometrics")->assertForbidden();
        $this->postJson("/api/visitors/{$orgBVisitor->id}/erase-biometrics")->assertForbidden();

        // Org A admin allowed for Org A records
        $this->postJson("/api/personnel/{$orgAPerson->id}/erase-biometrics")->assertOk();
        $this->postJson("/api/visitors/{$orgAVisitor->id}/erase-biometrics")->assertOk();
    }
}
