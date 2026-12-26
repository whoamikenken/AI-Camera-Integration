<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\PayrollPolicy;
use App\Models\User;
use App\Services\PayrollCycleService;
use App\Services\SettingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollCycleAndPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->org = Organization::firstOrFail();
        $this->admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->employeeUser = User::where('email', 'employee@camera.hub')->firstOrFail();
    }

    public function test_monthly_cycle_covers_exact_calendar_months_across_28_29_30_31_day_months(): void
    {
        $service = app(PayrollCycleService::class);

        $feb2025 = $service->resolvePeriod('monthly', 2025, 2);
        $this->assertSame('2025-02-01', $feb2025['period_start']);
        $this->assertSame('2025-02-28', $feb2025['period_end']);
        $this->assertSame(28, $feb2025['total_days']);

        $feb2024 = $service->resolvePeriod('monthly', 2024, 2);
        $this->assertSame('2024-02-01', $feb2024['period_start']);
        $this->assertSame('2024-02-29', $feb2024['period_end']);
        $this->assertSame(29, $feb2024['total_days']);

        $feb2028 = $service->resolvePeriod('monthly', 2028, 2);
        $this->assertSame('2028-02-01', $feb2028['period_start']);
        $this->assertSame('2028-02-29', $feb2028['period_end']);
        $this->assertSame(29, $feb2028['total_days']);

        $apr2026 = $service->resolvePeriod('monthly', 2026, 4);
        $this->assertSame('2026-04-01', $apr2026['period_start']);
        $this->assertSame('2026-04-30', $apr2026['period_end']);
        $this->assertSame(30, $apr2026['total_days']);

        $dec2026 = $service->resolvePeriod('monthly', 2026, 12);
        $jan2027 = $service->resolvePeriod('monthly', 2027, 1);
        $this->assertSame('2026-12-31', $dec2026['period_end']);
        $this->assertSame('2027-01-01', $jan2027['period_start']);
    }

    public function test_bimonthly_clamping_and_contiguity_across_all_scenarios_with_zero_gaps_or_overlaps(): void
    {
        $service = app(PayrollCycleService::class);
        $configs = [
            [15, 31],
            [10, 25],
            [15, 30],
            [14, 29],
            [15, 28],
        ];

        foreach ([2024, 2026] as $year) {
            foreach ($configs as [$d1, $d2]) {
                $periods = $service->previewPeriods('bi-monthly', $year, null, $d1, $d2);
                $this->assertCount(24, $periods);

                for ($i = 0; $i < count($periods); $i++) {
                    $p = $periods[$i];
                    $this->assertGreaterThanOrEqual(1, $p['total_days']);

                    if ($i > 0) {
                        $prevEnd = CarbonImmutable::parse($periods[$i - 1]['period_end']);
                        $currStart = CarbonImmutable::parse($p['period_start']);
                        $this->assertTrue(
                            $prevEnd->addDay()->isSameDay($currStart),
                            "Contiguity failed for ({$d1},{$d2}) in {$year} at index {$i}: {$prevEnd->toDateString()} -> {$currStart->toDateString()}"
                        );
                    }
                }
            }
        }

        // Spot-check specific clamping cases
        $feb2026P2 = $service->resolvePeriod('bi-monthly', 2026, 2, 2, 15, 31);
        $this->assertSame('2026-02-16', $feb2026P2['period_start']);
        $this->assertSame('2026-02-28', $feb2026P2['period_end']);
        $this->assertTrue($feb2026P2['clamped']);

        $feb2024P2 = $service->resolvePeriod('bi-monthly', 2024, 2, 2, 15, 31);
        $this->assertSame('2024-02-16', $feb2024P2['period_start']);
        $this->assertSame('2024-02-29', $feb2024P2['period_end']);
        $this->assertTrue($feb2024P2['clamped']);

        $feb2026P1_15_30 = $service->resolvePeriod('bi-monthly', 2026, 2, 1, 15, 30);
        $this->assertSame('2026-01-31', $feb2026P1_15_30['period_start']);
        $this->assertSame('2026-02-15', $feb2026P1_15_30['period_end']);

        $mar2024P1_15_28 = $service->resolvePeriod('bi-monthly', 2024, 3, 1, 15, 28);
        $this->assertSame('2024-02-29', $mar2024P1_15_28['period_start']);
        $this->assertSame('2024-03-15', $mar2024P1_15_28['period_end']);
    }

    public function test_policy_api_auto_provisions_updates_and_validates_cutoffs(): void
    {
        $indexRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/payroll/policies');

        $indexRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.default_policy.cycle_type', 'bi-monthly')
            ->assertJsonPath('data.default_policy.cutoff_1_end_day', 15)
            ->assertJsonPath('data.default_policy.cutoff_2_end_day', 31);

        $policyId = $indexRes->json('data.default_policy.id');

        // Invalid: D1 = 28
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/payroll/policies/{$policyId}", [
                'cycle_type' => 'bi-monthly',
                'cutoff_1_end_day' => 28,
                'cutoff_2_end_day' => 31,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cutoff_1_end_day']);

        // Invalid: D2 <= D1
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/payroll/policies/{$policyId}", [
                'cycle_type' => 'bi-monthly',
                'cutoff_1_end_day' => 25,
                'cutoff_2_end_day' => 10,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cutoff_2_end_day']);

        // Valid update to (10, 25)
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/payroll/policies/{$policyId}", [
                'cycle_type' => 'bi-monthly',
                'cutoff_1_end_day' => 10,
                'cutoff_2_end_day' => 25,
            ])
            ->assertOk()
            ->assertJsonPath('data.cutoff_1_end_day', 10)
            ->assertJsonPath('data.cutoff_2_end_day', 25);

        $this->assertSame(10, SettingService::get('payroll.cutoff_1_end_day', null, $this->org->id));
        $this->assertSame(25, SettingService::get('payroll.cutoff_2_end_day', null, $this->org->id));

        // Switch to monthly -> cutoffs become null
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/payroll/policies/{$policyId}", [
                'cycle_type' => 'monthly',
                'cutoff_1_end_day' => 10,
                'cutoff_2_end_day' => 25,
            ])
            ->assertOk()
            ->assertJsonPath('data.cycle_type', 'monthly')
            ->assertJsonPath('data.cutoff_1_end_day', null)
            ->assertJsonPath('data.cutoff_2_end_day', null);
    }

    public function test_cycle_preview_endpoint_and_rbac(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/payroll/cycles/preview?cycle_type=bi-monthly&year=2026&cutoff_1_end_day=15&cutoff_2_end_day=31')
            ->assertOk()
            ->assertJsonPath('data.cycle_type', 'bi-monthly')
            ->assertJsonCount(24, 'data.periods');

        // Employee without payroll.manage cannot update policies
        $policy = PayrollPolicy::create([
            'organization_id' => $this->org->id,
            'name' => 'Default',
            'cycle_type' => 'monthly',
            'is_default' => true,
        ]);

        $this->actingAs($this->employeeUser, 'sanctum')
            ->putJson("/api/payroll/policies/{$policy->id}", [
                'cycle_type' => 'bi-monthly',
                'cutoff_1_end_day' => 15,
                'cutoff_2_end_day' => 31,
            ])
            ->assertStatus(403);
    }

    public function test_attendance_summary_and_backwards_compatible_export_filter_by_cutoff(): void
    {
        $emp = Employee::create([
            'organization_id' => $this->org->id,
            'employee_code' => 'EMP-9001',
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'employment_type' => 'full_time',
            'employment_status' => 'probation',
            'date_of_joining' => '2026-01-01',
        ]);

        AttendanceRecord::create([
            'employee_id' => $emp->id,
            'date' => '2026-02-10',
            'status' => 'present',
            'total_work_hours' => 8.0,
            'overtime_hours' => 1.5,
            'late_minutes' => 5,
            'early_out_minutes' => 0,
        ]);

        AttendanceRecord::create([
            'employee_id' => $emp->id,
            'date' => '2026-02-20',
            'status' => 'present',
            'total_work_hours' => 8.0,
            'overtime_hours' => 0.0,
            'late_minutes' => 0,
            'early_out_minutes' => 0,
        ]);

        // Bi-monthly Cut-Off 1 (2026-02-01 .. 2026-02-15) should only include Feb 10
        $resC1 = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/payroll/attendance-summary?cycle_type=bi-monthly&year=2026&month=2&cutoff_sequence=1&cutoff_1_end_day=15&cutoff_2_end_day=31');

        $resC1->assertOk()
            ->assertJsonPath('period_start', '2026-02-01')
            ->assertJsonPath('period_end', '2026-02-15')
            ->assertJsonPath('data.0.present_days', 1)
            ->assertJsonPath('data.0.overtime_hours', 1.5);

        // Legacy export without cycle params defaults to full calendar month (2 present days)
        $legacyRes = $this->actingAs($this->admin, 'sanctum')
            ->get('/api/payroll/export?month=2&year=2026&format=json');

        $legacyRes->assertOk();
        $decoded = json_decode($legacyRes->streamedContent(), true);
        $this->assertSame('2026-02-01', $decoded['period_start']);
        $this->assertSame('2026-02-28', $decoded['period_end']);
        $this->assertSame(2, $decoded['data'][0]['present_days']);
    }
}
