<?php

namespace Tests\Feature;

use App\Jobs\SyncPersonnelJob;
use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Personnel;
use App\Models\SyncTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UiUxFindingsBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_r2_migrations_create_required_tables(): void
    {
        $this->assertTrue(Schema::hasTable('payslips'));
        $this->assertTrue(Schema::hasTable('payroll_runs'));
        $this->assertTrue(Schema::hasTable('overtime_requests'));
    }

    public function test_access_logs_returns_records_when_empty_query_params_are_sent(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-LOG-01',
            'name' => 'Main Gate Camera',
            'ip_address' => '192.168.1.50',
            'port' => 1883,
            'is_active' => true,
        ]);

        AccessLog::create([
            'device_id' => $device->device_id,
            'person_name' => 'Alice Whitelist',
            'customize_id' => 1001,
            'verify_status' => 1,
            'person_type' => 0,
            'similarity' => 96.50,
            'captured_at' => now()->subMinutes(3),
        ]);

        AccessLog::create([
            'device_id' => $device->device_id,
            'person_name' => 'Bob Rejected',
            'customize_id' => 1002,
            'verify_status' => 2,
            'person_type' => 1,
            'similarity' => 88.25,
            'captured_at' => now()->subMinutes(2),
        ]);

        AccessLog::create([
            'device_id' => $device->device_id,
            'person_name' => 'Charlie Unregistered',
            'customize_id' => 1003,
            'verify_status' => 3,
            'person_type' => 0,
            'similarity' => 45.00,
            'captured_at' => now()->subMinute(),
        ]);

        // Empty query string values are converted to null by ConvertEmptyStringsToNull;
        // the controller must NOT filter by verify_status = 0 or person_type = 0.
        $response = $this->getJson('/api/access-logs?search=&verify_status=&person_type=&device_id=&min_similarity=&from=&to=');

        $response->assertOk()
            ->assertJsonPath('total', 3);

        // Explicit filters (including zero value for person_type = 0 Whitelist) must still apply.
        $this->getJson('/api/access-logs?verify_status=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.person_name', 'Alice Whitelist');

        $this->getJson('/api/access-logs?person_type=0')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson('/api/access-logs?person_type=1')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.person_name', 'Bob Rejected');

        $this->getJson('/api/access-logs?min_similarity=90')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.person_name', 'Alice Whitelist');
    }

    public function test_device_last_heartbeat_only_update_is_excluded_from_audit_logs_while_admin_edits_are_recorded(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-HB-AUDIT-01',
            'name' => 'Lobby Camera',
            'ip_address' => '192.168.1.60',
            'port' => 1883,
            'is_active' => true,
        ]);

        AuditLog::query()->delete();

        // Automated heartbeat-only update must NOT write an audit_logs row.
        $device->update(['last_heartbeat_at' => now()]);
        $this->assertDatabaseCount('audit_logs', 0);

        // Real admin edit to name/ip_address MUST create an audit_logs row.
        $device->update([
            'name' => 'Main Entrance Camera',
            'ip_address' => '192.168.1.61',
        ]);

        $this->assertDatabaseCount('audit_logs', 1);
        $editLog = AuditLog::first();
        $this->assertSame('update', $editLog->action);
        $this->assertSame(Device::class, $editLog->auditable_type);
        $this->assertSame((string) $device->id, $editLog->auditable_id);
        $this->assertSame('Main Entrance Camera', $editLog->new_values['name'] ?? null);
        $this->assertSame('192.168.1.61', $editLog->new_values['ip_address'] ?? null);
        $this->assertArrayNotHasKey('last_heartbeat_at', $editLog->new_values);

        // Mixed edit (port + last_heartbeat_at) still records port and excludes last_heartbeat_at.
        $device->update([
            'port' => 8089,
            'last_heartbeat_at' => now()->addMinute(),
        ]);

        $this->assertDatabaseCount('audit_logs', 2);
        $mixedLog = AuditLog::orderByDesc('id')->first();
        $this->assertSame(8089, $mixedLog->new_values['port'] ?? null);
        $this->assertArrayNotHasKey('last_heartbeat_at', $mixedLog->new_values);
    }

    public function test_audit_logs_index_hides_historical_heartbeat_rows_by_default_and_supports_include_heartbeats(): void
    {
        AuditLog::query()->delete();

        $heartbeatOnly = AuditLog::create([
            'action' => 'update',
            'auditable_type' => Device::class,
            'auditable_id' => '8',
            'description' => 'update on Device #8',
            'old_values' => ['last_heartbeat_at' => now()->subMinutes(2)->toIso8601String()],
            'new_values' => ['last_heartbeat_at' => now()->subMinute()->toIso8601String()],
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subMinutes(5),
        ]);

        $realDeviceEdit = AuditLog::create([
            'user_id' => $this->authenticatedUser->id,
            'action' => 'update',
            'auditable_type' => Device::class,
            'auditable_id' => '8',
            'description' => 'update on Device #8',
            'old_values' => ['name' => 'Old Cam'],
            'new_values' => ['name' => 'New Cam'],
            'ip_address' => '10.0.0.5',
            'created_at' => now()->subMinutes(4),
        ]);

        $mixedDeviceEdit = AuditLog::create([
            'user_id' => $this->authenticatedUser->id,
            'action' => 'update',
            'auditable_type' => Device::class,
            'auditable_id' => '8',
            'description' => 'update on Device #8',
            'old_values' => ['name' => 'New Cam', 'last_heartbeat_at' => now()->subMinutes(3)->toIso8601String()],
            'new_values' => ['name' => 'Renamed Cam', 'last_heartbeat_at' => now()->subMinutes(2)->toIso8601String()],
            'ip_address' => '10.0.0.5',
            'created_at' => now()->subMinutes(3),
        ]);

        $nullEntityLog = AuditLog::create([
            'user_id' => $this->authenticatedUser->id,
            'action' => 'update',
            'auditable_type' => null,
            'auditable_id' => null,
            'description' => 'Manual system maintenance update',
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '10.0.0.5',
            'created_at' => now()->subMinutes(2),
        ]);

        $loginLog = AuditLog::create([
            'user_id' => $this->authenticatedUser->id,
            'action' => 'login',
            'auditable_type' => User::class,
            'auditable_id' => (string) $this->authenticatedUser->id,
            'description' => 'User logged in',
            'old_values' => null,
            'new_values' => null,
            'ip_address' => '10.0.0.5',
            'created_at' => now()->subMinute(),
        ]);

        // Default: excludes historical heartbeat-only Device update, keeps all other logs.
        $defaultResponse = $this->getJson('/api/audit-logs');
        $defaultResponse->assertOk()->assertJsonPath('total', 4);
        $defaultIds = collect($defaultResponse->json('data'))->pluck('id')->all();
        $this->assertNotContains($heartbeatOnly->id, $defaultIds);
        $this->assertContains($realDeviceEdit->id, $defaultIds);
        $this->assertContains($mixedDeviceEdit->id, $defaultIds);
        $this->assertContains($nullEntityLog->id, $defaultIds);
        $this->assertContains($loginLog->id, $defaultIds);

        // Explicit include_heartbeats=0 still excludes historical heartbeat-only row.
        $this->getJson('/api/audit-logs?include_heartbeats=0')
            ->assertOk()
            ->assertJsonPath('total', 4);

        // Explicit include_heartbeats=1 includes the historical heartbeat-only row.
        $includedResponse = $this->getJson('/api/audit-logs?include_heartbeats=1');
        $includedResponse->assertOk()->assertJsonPath('total', 5);
        $includedIds = collect($includedResponse->json('data'))->pluck('id')->all();
        $this->assertContains($heartbeatOnly->id, $includedIds);
    }

    public function test_bulk_retry_failed_sync_tasks_requeues_all_failed_tasks_and_returns_count(): void
    {
        Queue::fake();

        $device = Device::create([
            'device_id' => 'CAM-BULK-RETRY-01',
            'name' => 'Bulk Retry Camera',
            'ip_address' => '192.168.1.90',
            'port' => 1883,
            'is_active' => true,
        ]);

        $person1 = Personnel::create([
            'customize_id' => 5001,
            'name' => 'Failed Person One',
            'person_type' => 0,
        ]);

        $person2 = Personnel::create([
            'customize_id' => 5002,
            'name' => 'Failed Person Two',
            'person_type' => 0,
        ]);

        // Clear any sync tasks created by PersonnelObserver
        SyncTask::query()->delete();
        Queue::fake();

        $failed1 = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person1->id,
            'action' => 'ADD',
            'status' => 'FAILED',
            'attempts' => 1,
            'error_message' => 'Camera error 464: get pic feature fail',
        ]);

        $failed2 = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person2->id,
            'action' => 'EDIT',
            'status' => 'FAILED',
            'attempts' => 2,
            'error_message' => 'MQTT timeout',
        ]);

        $completed = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person1->id,
            'action' => 'ADD',
            'status' => 'COMPLETED',
            'attempts' => 1,
        ]);

        $pending = SyncTask::create([
            'device_id' => $device->device_id,
            'personnel_id' => $person2->id,
            'action' => 'ADD',
            'status' => 'PENDING',
            'attempts' => 0,
        ]);

        $response = $this->postJson('/api/sync-tasks/retry-failed');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'retried_count' => 2,
            ])
            ->assertJsonStructure(['success', 'retried_count', 'message']);

        Queue::assertPushed(SyncPersonnelJob::class, 2);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $failed1->id,
            'status' => 'PENDING',
            'attempts' => 2,
            'error_message' => null,
        ]);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $failed2->id,
            'status' => 'PENDING',
            'attempts' => 3,
            'error_message' => null,
        ]);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $completed->id,
            'status' => 'COMPLETED',
            'attempts' => 1,
        ]);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $pending->id,
            'status' => 'PENDING',
            'attempts' => 0,
        ]);

        // Re-running with no FAILED tasks remaining returns retried_count = 0.
        $secondResponse = $this->postJson('/api/sync-tasks/retry-failed');
        $secondResponse->assertOk()
            ->assertJson([
                'success' => true,
                'retried_count' => 0,
            ]);
    }

    public function test_bulk_retry_failed_sync_tasks_supports_device_id_filter_and_enforces_permissions(): void
    {
        Queue::fake();

        Device::create([
            'device_id' => 'CAM-FILTER-A',
            'name' => 'Camera A',
            'ip_address' => '192.168.1.91',
            'is_active' => true,
        ]);

        Device::create([
            'device_id' => 'CAM-FILTER-B',
            'name' => 'Camera B',
            'ip_address' => '192.168.1.92',
            'is_active' => true,
        ]);

        $taskA = SyncTask::create([
            'device_id' => 'CAM-FILTER-A',
            'personnel_id' => null,
            'action' => 'DELETE',
            'status' => 'FAILED',
            'attempts' => 1,
            'error_message' => 'Offline',
        ]);

        $taskB = SyncTask::create([
            'device_id' => 'CAM-FILTER-B',
            'personnel_id' => null,
            'action' => 'DELETE',
            'status' => 'FAILED',
            'attempts' => 1,
            'error_message' => 'Offline',
        ]);

        $this->postJson('/api/sync-tasks/retry-failed', ['device_id' => 'CAM-FILTER-A'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'retried_count' => 1,
            ]);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $taskA->id,
            'status' => 'PENDING',
            'attempts' => 2,
        ]);

        $this->assertDatabaseHas('sync_tasks', [
            'id' => $taskB->id,
            'status' => 'FAILED',
            'attempts' => 1,
        ]);

        // Unprivileged user without personnel.sync or devices.manage receives 403.
        $this->authenticateTestUser('viewer-only');
        $this->postJson('/api/sync-tasks/retry-failed')
            ->assertForbidden();
    }
}
