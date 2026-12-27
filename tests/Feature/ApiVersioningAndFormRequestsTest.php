<?php

namespace Tests\Feature;

use App\Http\Requests\OverrideAttendanceRequest;
use App\Http\Requests\StoreNotificationChannelRequest;
use App\Http\Requests\StoreOvertimeRequest;
use App\Http\Requests\StorePayrollRunRequest;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\PayrollPolicy;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ExternalNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

class ApiVersioningAndFormRequestsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $adminA;
    private Employee $employeeA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::create([
            'name' => 'Alpha Corp',
            'code' => 'ALPHA-V1',
            'timezone' => 'Asia/Manila',
        ]);

        $this->orgB = Organization::create([
            'name' => 'Beta Corp',
            'code' => 'BETA-V1',
            'timezone' => 'Asia/Manila',
        ]);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $allPerms = [
            'devices.view', 'devices.manage',
            'personnel.view',
            'visitors.view', 'visitors.manage',
            'attendance.view', 'attendance.manage', 'attendance.approve', 'selfservice.view',
            'payroll.view', 'payroll.manage', 'payroll.approve', 'payroll.finalize',
            'settings.view', 'settings.manage',
            'roles.manage',
        ];

        $permIds = [];
        foreach ($allPerms as $slug) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'group' => explode('.', $slug)[0]]);
            $permIds[] = $perm->id;
        }
        $adminRole->permissions()->sync($permIds);

        $this->adminA = User::factory()->create([
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->employeeA = Employee::create([
            'organization_id' => $this->orgA->id,
            'employee_code' => 'EMP-V1-001',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.v1@example.com',
            'employment_status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        ExternalNotificationService::setDnsResolver(null);
        parent::tearDown();
    }

    public function test_modular_domain_route_files_exist_and_v1_has_full_parity_with_unversioned_api(): void
    {
        $expectedFiles = [
            'routes/api/v1/admin.php',
            'routes/api/v1/devices.php',
            'routes/api/v1/telemetry.php',
            'routes/api/v1/attendance.php',
            'routes/api/v1/visitors.php',
            'routes/api/v1/bots.php',
            'routes/api/v1/payroll.php',
        ];

        foreach ($expectedFiles as $relativePath) {
            $this->assertFileExists(base_path($relativePath), "Expected modular route file {$relativePath} to exist.");
        }

        $v1Routes = [];
        $legacyRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $methods = implode('|', $route->methods());
            $action = $route->getActionName();

            if (str_starts_with($uri, 'api/v1/')) {
                $suffix = substr($uri, strlen('api/v1/'));
                $v1Routes["{$methods} {$suffix}"] = [
                    'action' => $action,
                    'middleware' => $route->gatherMiddleware(),
                ];
            } elseif (str_starts_with($uri, 'api/')) {
                $suffix = substr($uri, strlen('api/'));
                $legacyRoutes["{$methods} {$suffix}"] = [
                    'action' => $action,
                    'middleware' => $route->gatherMiddleware(),
                ];
            }
        }

        $this->assertGreaterThan(200, count($v1Routes), 'Expected all API routes to be mounted under /api/v1/*.');

        foreach ($v1Routes as $signature => $v1Meta) {
            $this->assertArrayHasKey($signature, $legacyRoutes, "Missing backwards-compatible /api alias for {$signature}");
            $this->assertSame($v1Meta['action'], $legacyRoutes[$signature]['action'], "Action mismatch for {$signature}");
            $this->assertSame($v1Meta['middleware'], $legacyRoutes[$signature]['middleware'], "Middleware mismatch for {$signature}");
        }

        // Verify named routes are uniquely prefixed on v1 and preserved on unversioned /api
        $this->assertTrue(Route::has('media.show'));
        $this->assertTrue(Route::has('v1.media.show'));
        $this->assertTrue(Route::has('roles.index'));
        $this->assertTrue(Route::has('v1.roles.index'));
        $this->assertTrue(Route::has('access-schedule-rules.index'));
        $this->assertTrue(Route::has('v1.access-schedule-rules.index'));
    }

    public function test_route_list_and_route_cache_succeed_without_duplicate_route_names(): void
    {
        $listExit = Artisan::call('route:list', ['--path' => 'api/v1']);
        $this->assertSame(0, $listExit, 'php artisan route:list --path=api/v1 should succeed.');
        $this->assertStringContainsString('api/v1/payroll/runs', Artisan::output());

        try {
            $cacheExit = Artisan::call('route:cache');
            $this->assertSame(0, $cacheExit, 'php artisan route:cache should succeed with both /api/v1 and /api mounted.');
        } finally {
            Artisan::call('route:clear');
        }
    }

    public function test_live_http_parity_across_domains_for_api_v1_and_api_aliases(): void
    {
        // Unauthenticated public endpoint
        $this->getJson('/api/settings/public')->assertOk();
        $this->getJson('/api/v1/settings/public')->assertOk();

        // Authenticated endpoints across every domain
        $endpoints = [
            'devices',
            'payroll/runs',
            'overtime-requests',
            'visitors',
            'bots/integrations',
            'notification-channels',
            'access-logs',
            'roles',
        ];

        foreach ($endpoints as $endpoint) {
            $legacy = $this->actingAs($this->adminA, 'sanctum')->getJson("/api/{$endpoint}");
            $v1 = $this->actingAs($this->adminA, 'sanctum')->getJson("/api/v1/{$endpoint}");

            $legacy->assertOk();
            $v1->assertOk();
        }
    }

    public function test_controllers_bind_dedicated_form_requests(): void
    {
        $bindings = [
            [\App\Http\Controllers\PayrollRunController::class, 'store', StorePayrollRunRequest::class],
            [\App\Http\Controllers\OvertimeRequestController::class, 'store', StoreOvertimeRequest::class],
            [\App\Http\Controllers\NotificationChannelController::class, 'store', StoreNotificationChannelRequest::class],
            [\App\Http\Controllers\AttendanceController::class, 'override', OverrideAttendanceRequest::class],
        ];

        foreach ($bindings as [$controller, $method, $expectedRequest]) {
            $ref = new ReflectionMethod($controller, $method);
            $firstParam = $ref->getParameters()[0] ?? null;
            $this->assertNotNull($firstParam);
            $this->assertSame($expectedRequest, $firstParam->getType()?->getName(), "{$controller}::{$method} should type-hint {$expectedRequest}");
        }
    }

    public function test_store_payroll_run_form_request_validation_and_api_response_on_v1_and_legacy(): void
    {
        $otherOrgPolicy = PayrollPolicy::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Org B Policy',
            'cycle_type' => PayrollPolicy::CYCLE_BIMONTHLY,
            'cutoff_1_end_day' => 15,
            'cutoff_2_end_day' => 31,
            'ot_multipliers' => PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
            'effective_from' => '2026-01-01',
            'is_default' => true,
        ]);

        // Missing required period_year/period_month + invalid cycle_type + cross-org policy
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/payroll/runs', [
                'payroll_policy_id' => $otherOrgPolicy->id,
                'cycle_type' => 'weekly-invalid',
                'period_start' => '2026-05-15',
                'period_end' => '2026-05-01',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payroll_policy_id', 'cycle_type', 'period_year', 'period_month', 'period_end']);

        // Valid creation on /api/v1 returns standardized ApiResponse 201 envelope
        $res = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/payroll/runs', [
                'cycle_type' => 'bi-monthly',
                'period_year' => 2026,
                'period_month' => 5,
                'cutoff_sequence' => 1,
            ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.version', 'v1')
            ->assertJsonPath('data.period_year', 2026)
            ->assertJsonPath('data.period_month', 5);

        // Index returns standardized paginated ApiResponse
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/v1/payroll/runs')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.version', 'v1')
            ->assertJsonPath('total', 1);
    }

    public function test_store_overtime_form_request_validation_and_api_response(): void
    {
        // Invalid payload
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/overtime-requests', [
                'requested_minutes' => 2000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['work_date', 'requested_minutes', 'reason']);

        // Valid payload via /api/v1
        $res = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/overtime-requests', [
                'employee_id' => $this->employeeA->id,
                'work_date' => '2026-05-10',
                'requested_minutes' => 90,
                'reason' => 'Production deployment support',
            ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.version', 'v1')
            ->assertJsonPath('data.requested_minutes', 90)
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_store_notification_channel_form_request_validation_and_ssrf_guard(): void
    {
        // Missing telegram credentials
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/notification-channels', [
                'name' => 'Ops Telegram',
                'driver' => 'telegram',
                'config' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['config.bot_token', 'config.chat_id']);

        // SSRF private IP blocked on webhook
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/notification-channels', [
                'name' => 'Blocked Webhook',
                'driver' => 'webhook',
                'config' => [
                    'webhook_url' => 'http://127.0.0.1:8080/internal',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['config.webhook_url']);

        // Valid Telegram channel succeeds with standardized ApiResponse
        $res = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/v1/notification-channels', [
                'name' => 'Ops Telegram',
                'driver' => 'telegram',
                'config' => [
                    'bot_token' => '123456:ABC-DEF-test-token',
                    'chat_id' => '-100123456789',
                ],
            ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.version', 'v1')
            ->assertJsonPath('data.name', 'Ops Telegram')
            ->assertJsonPath('data.driver', 'telegram');
    }

    public function test_override_attendance_form_request_validation_and_update(): void
    {
        $record = AttendanceRecord::create([
            'employee_id' => $this->employeeA->id,
            'date' => '2026-05-10',
            'status' => 'absent',
            'source' => 'auto',
        ]);

        // Missing remarks and invalid status rejected
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/v1/attendance/{$record->id}/override", [
                'status' => 'not_a_valid_status',
                'total_work_hours' => -3,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status', 'total_work_hours', 'remarks']);

        // Valid override via /api/v1
        $res = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/v1/attendance/{$record->id}/override", [
                'status' => 'present',
                'total_work_hours' => 8.5,
                'overtime_hours' => 1.5,
                'remarks' => 'Verified biometric hardware outage',
            ]);

        $res->assertOk()
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.worked_minutes', 510)
            ->assertJsonPath('data.overtime_minutes', 90);
    }
}
