<?php

namespace Tests\Feature;

use App\Models\AccessLog;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Personnel;
use App\Services\CameraHttpService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class Wave1P0AndHygieneTest extends TestCase
{
    use RefreshDatabase;

    public function test_query_exception_on_api_route_returns_503_with_correlation_id_and_hides_sql(): void
    {
        config(['app.debug' => true]);

        Log::spy();

        Route::middleware('api')->get('/api/_test/query-exception', function () {
            throw new QueryException(
                'pgsql',
                'SELECT secret_col FROM secret_table WHERE id = ?',
                [1],
                new \PDOException('SQLSTATE[42P01]: Undefined table: secret_table')
            );
        });

        $response = $this->getJson('/api/_test/query-exception');

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Service temporarily unavailable',
                'code' => 503,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'code',
                'meta' => ['timestamp', 'version', 'correlation_id'],
            ]);

        $correlationId = $response->json('meta.correlation_id');
        $this->assertTrue(Str::isUuid($correlationId));
        $this->assertSame($correlationId, $response->headers->get('X-Correlation-Id'));

        $body = $response->getContent();
        $this->assertStringNotContainsString('secret_table', $body);
        $this->assertStringNotContainsString('SQLSTATE', $body);

        Log::shouldHaveReceived('error')
            ->withArgs(function (string $message, array $context) use ($correlationId) {
                return $message === 'Database error on API request'
                    && ($context['correlation_id'] ?? null) === $correlationId
                    && str_contains((string) ($context['message'] ?? ''), 'secret_table');
            });
    }

    public function test_pdo_exception_on_api_route_returns_503_with_correlation_id(): void
    {
        config(['app.debug' => true]);

        Route::middleware('api')->get('/api/_test/pdo-exception', function () {
            throw new \PDOException('SQLSTATE[08006] [7] connection to server at "10.0.0.5" failed');
        });

        $response = $this->getJson('/api/_test/pdo-exception');

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
                'message' => 'Service temporarily unavailable',
                'code' => 503,
            ]);

        $correlationId = $response->json('meta.correlation_id');
        $this->assertTrue(Str::isUuid($correlationId));
        $this->assertStringNotContainsString('10.0.0.5', $response->getContent());
    }

    public function test_device_heartbeat_updates_do_not_create_audit_logs(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-HB-AUDIT-01',
            'name' => 'Heartbeat Audit Gate',
            'ip_address' => '192.168.10.25',
            'port' => 8080,
            'username' => 'admin',
            'password' => 'admin',
            'device_type' => 0,
            'is_active' => true,
        ]);

        // Clear the initial 'create' audit log so we strictly measure updates
        AuditLog::where('auditable_type', Device::class)
            ->where('auditable_id', (string) $device->id)
            ->delete();

        // 1. Direct Eloquent heartbeat-only update must not create an audit_logs row
        $device->update(['last_heartbeat_at' => now()]);

        $this->assertSame(
            0,
            AuditLog::where('auditable_type', Device::class)
                ->where('auditable_id', (string) $device->id)
                ->count()
        );

        // 2. CameraHttpService heartbeat update must not create an audit_logs row
        Http::fake([
            'http://192.168.10.25:8080/action/GetSysParam' => Http::response([
                'operator' => 'GetSysParam',
                'code' => 200,
                'info' => [
                    'Result' => 'Ok',
                    'DeviceID' => 'CAM-HB-AUDIT-01',
                ],
            ], 200),
        ]);

        $result = app(CameraHttpService::class)->getSysParam($device);
        $this->assertTrue($result['success']);

        $this->assertSame(
            0,
            AuditLog::where('auditable_type', Device::class)
                ->where('auditable_id', (string) $device->id)
                ->count()
        );

        // 3. Updating a real audited attribute (name) MUST still create an audit_logs row
        $device->update(['name' => 'Heartbeat Audit Gate Renamed']);

        $this->assertSame(
            1,
            AuditLog::where('auditable_type', Device::class)
                ->where('auditable_id', (string) $device->id)
                ->where('action', 'update')
                ->count()
        );
    }

    public function test_empty_filter_params_return_unfiltered_counts_for_access_logs_and_personnel(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-FILTER-01',
            'name' => 'Filter Gate',
            'ip_address' => '192.168.10.30',
            'port' => 8080,
            'is_active' => true,
        ]);

        Personnel::create([
            'customize_id' => 9001,
            'name' => 'Alice Whitelist',
            'person_type' => 0,
            'temp_valid' => 0,
        ]);

        Personnel::create([
            'customize_id' => 9002,
            'name' => 'Bob Blacklist',
            'person_type' => 1,
            'temp_valid' => 1,
        ]);

        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => 9001,
            'person_name' => 'Alice Whitelist',
            'verify_status' => 1,
            'person_type' => 0,
            'similarity' => 98.5,
            'captured_at' => now()->subMinutes(5),
        ]);

        AccessLog::create([
            'device_id' => $device->device_id,
            'customize_id' => 9002,
            'person_name' => 'Bob Blacklist',
            'verify_status' => 2,
            'person_type' => 1,
            'similarity' => 85.0,
            'captured_at' => now()->subMinutes(2),
        ]);

        // Personnel: empty filters must return all 2 records
        $personnelEmpty = $this->getJson('/api/personnel?person_type=&temp_valid=&search=');
        $personnelEmpty->assertOk();
        $this->assertSame(2, $personnelEmpty->json('total'));

        // Personnel: explicit zero filters must still filter (person_type=0, temp_valid=0 -> 1 record)
        $personnelZero = $this->getJson('/api/personnel?person_type=0&temp_valid=0');
        $personnelZero->assertOk();
        $this->assertSame(1, $personnelZero->json('total'));
        $this->assertSame('Alice Whitelist', $personnelZero->json('data.0.name'));

        // Access logs: empty filters must return all 2 records
        $logsEmpty = $this->getJson('/api/access-logs?device_id=&verify_status=&person_type=&min_similarity=&search=&from=&to=');
        $logsEmpty->assertOk();
        $this->assertSame(2, $logsEmpty->json('total'));

        // Access logs: explicit zero person_type filter must return 1 record
        $logsZero = $this->getJson('/api/access-logs?person_type=0');
        $logsZero->assertOk();
        $this->assertSame(1, $logsZero->json('total'));
        $this->assertSame('Alice Whitelist', $logsZero->json('data.0.person_name'));
    }
}
