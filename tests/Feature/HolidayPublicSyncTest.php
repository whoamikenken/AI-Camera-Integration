<?php

namespace Tests\Feature;

use App\Models\Holiday;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HolidayPublicSyncTest extends TestCase
{
    use RefreshDatabase;

    protected bool $disableAutoAuth = true;

    protected User $adminUser;
    protected User $employeeUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $org = Organization::create([
            'name' => 'Apex Dynamics Corp.',
            'code' => 'APEX-HQ',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $this->adminUser = User::factory()->create(['organization_id' => $org->id]);
        $this->adminUser->roles()->attach(Role::where('slug', 'admin')->firstOrFail()->id);

        $this->employeeUser = User::factory()->create(['organization_id' => $org->id]);
        $this->employeeUser->roles()->attach(Role::where('slug', 'employee')->firstOrFail()->id);
    }

    public function test_sync_public_holidays_requires_manage_permission(): void
    {
        Sanctum::actingAs($this->employeeUser);

        $response = $this->postJson('/api/holidays/sync-public', ['year' => 2026]);

        $response->assertStatus(403);
    }

    public function test_sync_public_holidays_imports_and_deduplicates_philippine_holidays(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Pre-seed one recurring holiday (like New Year's Day from an older seeder)
        Holiday::create([
            'name' => "New Year's Day",
            'date' => '2025-01-01',
            'type' => 'regular',
            'is_recurring' => true,
        ]);

        Cache::put('holidays_2026', ['stale'], 3600);
        Cache::put('holiday_ids_2026', [999], 3600);

        Http::fake([
            'https://date.nager.at/api/v3/PublicHolidays/2026/PH' => Http::response([
                ['date' => '2026-01-01', 'name' => "New Year's Day", 'fixed' => true],
                ['date' => '2026-04-02', 'name' => 'Maundy Thursday', 'fixed' => false],
                ['date' => '2026-06-12', 'name' => 'Independence Day', 'fixed' => true],
            ], 200),
        ]);

        $response = $this->postJson('/api/holidays/sync-public', ['year' => 2026]);

        $response->assertOk()
            ->assertJsonPath('year', 2026)
            ->assertJsonPath('country', 'PH')
            ->assertJsonPath('added', 2)
            ->assertJsonPath('skipped', 1);

        $this->assertDatabaseHas('holidays', [
            'name' => 'Maundy Thursday',
            'type' => 'public',
            'is_recurring' => false,
        ]);
        $this->assertDatabaseHas('holidays', [
            'name' => 'Independence Day',
            'type' => 'public',
            'is_recurring' => true,
        ]);
        $this->assertFalse(Cache::has('holidays_2026'));
        $this->assertFalse(Cache::has('holiday_ids_2026'));

        // Re-running should be idempotent
        $second = $this->postJson('/api/holidays/sync-public', ['year' => 2026]);
        $second->assertOk()
            ->assertJsonPath('added', 0)
            ->assertJsonPath('skipped', 3);
    }

    public function test_sync_public_holidays_handles_upstream_api_failure(): void
    {
        Sanctum::actingAs($this->adminUser);

        Http::fake([
            'https://date.nager.at/api/v3/PublicHolidays/2026/PH' => Http::response([], 503),
        ]);

        $response = $this->postJson('/api/holidays/sync-public', ['year' => 2026]);

        $response->assertStatus(502);
    }
}
