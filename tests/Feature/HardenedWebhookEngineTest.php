<?php

namespace Tests\Feature;

use App\Jobs\SendExternalNotificationJob;
use App\Models\NotificationChannel;
use App\Models\NotificationChannelDelivery;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\ExternalNotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class HardenedWebhookEngineTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;
    private Organization $orgB;
    private User $adminA;
    private User $adminB;
    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        ExternalNotificationService::setDnsResolver(null);
        ExternalNotificationService::invalidateActiveChannelsCache();

        $this->orgA = Organization::create([
            'name' => 'Tenant Alpha Corp',
            'code' => 'ALPHA-' . strtoupper(substr(uniqid(), -5)),
            'is_active' => true,
        ]);

        $this->orgB = Organization::create([
            'name' => 'Tenant Beta Corp',
            'code' => 'BETA-' . strtoupper(substr(uniqid(), -5)),
            'is_active' => true,
        ]);

        $adminRole = Role::where('slug', 'admin')->firstOrFail();

        $this->adminA = User::create([
            'name' => 'Admin Alpha',
            'email' => 'admin-alpha-' . uniqid() . '@camera.hub',
            'password' => bcrypt('password123'),
            'organization_id' => $this->orgA->id,
            'is_active' => true,
        ]);
        $this->adminA->roles()->sync([$adminRole->id]);

        $this->adminB = User::create([
            'name' => 'Admin Beta',
            'email' => 'admin-beta-' . uniqid() . '@camera.hub',
            'password' => bcrypt('password123'),
            'organization_id' => $this->orgB->id,
            'is_active' => true,
        ]);
        $this->adminB->roles()->sync([$adminRole->id]);

        $this->superAdmin = User::where('email', 'admin@camera.hub')->firstOrFail();
    }

    protected function tearDown(): void
    {
        ExternalNotificationService::setDnsResolver(null);
        ExternalNotificationService::invalidateActiveChannelsCache();
        parent::tearDown();
    }

    public function test_hmac_sha256_signature_and_secret_rotation(): void
    {
        // Deterministic public DNS resolution for test webhook domain
        ExternalNotificationService::setDnsResolver(static fn () => ['93.184.216.34']);

        Http::fake([
            'https://hooks.example.com/*' => Http::response(['received' => true], 200),
        ]);

        // Creating a webhook channel auto-generates an encrypted signing secret and returns it once
        $createRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/notification-channels', [
                'name' => 'Signed SIEM Webhook',
                'driver' => 'webhook',
                'min_level' => 'info',
                'categories' => ['all'],
                'config' => [
                    'webhook_url' => 'https://hooks.example.com/siem',
                ],
            ]);

        $createRes->assertCreated()
            ->assertJsonPath('data.has_signing_secret', true);

        $initialSecret = $createRes->json('signing_secret');
        $this->assertIsString($initialSecret);
        $this->assertStringStartsWith('whsec_', $initialSecret);

        $channelId = $createRes->json('data.id');
        $channel = NotificationChannel::findOrFail($channelId);

        // Secret is encrypted at rest and hidden from model JSON
        $rawRow = DB::table('notification_channels')->where('id', $channelId)->first();
        $this->assertNotSame($initialSecret, $rawRow->signing_secret);
        $this->assertSame($initialSecret, $channel->signing_secret);
        $this->assertArrayNotHasKey('signing_secret', $channel->toArray());

        // Subsequent GET index never leaks the raw signing secret
        $indexRes = $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/notification-channels');
        $indexRes->assertOk();
        $this->assertStringNotContainsString($initialSecret, $indexRes->getContent());

        // Send test delivery and verify HMAC-SHA256 signature & delivery ID headers
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelId}/test")
            ->assertOk();

        $delivery = NotificationChannelDelivery::where('notification_channel_id', $channelId)->firstOrFail();

        Http::assertSent(function ($request) use ($initialSecret, $delivery) {
            $sigHeader = $request->header(ExternalNotificationService::SIGNATURE_HEADER)[0] ?? '';
            $deliveryIdHeader = $request->header(ExternalNotificationService::DELIVERY_ID_HEADER)[0] ?? '';
            $expectedSig = 'sha256=' . hash_hmac('sha256', $request->body(), $initialSecret);

            return $request->url() === 'https://hooks.example.com/siem'
                && $deliveryIdHeader === $delivery->idempotency_key
                && hash_equals($expectedSig, $sigHeader);
        });

        // Rotate secret and confirm subsequent deliveries sign with the new secret
        $rotateRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelId}/rotate-secret");
        $rotateRes->assertOk();

        $rotatedSecret = $rotateRes->json('signing_secret');
        $this->assertIsString($rotatedSecret);
        $this->assertNotSame($initialSecret, $rotatedSecret);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelId}/test")
            ->assertOk();

        $latestDelivery = NotificationChannelDelivery::where('notification_channel_id', $channelId)
            ->orderByDesc('id')
            ->firstOrFail();

        Http::assertSent(function ($request) use ($rotatedSecret, $latestDelivery) {
            $sigHeader = $request->header(ExternalNotificationService::SIGNATURE_HEADER)[0] ?? '';
            $deliveryIdHeader = $request->header(ExternalNotificationService::DELIVERY_ID_HEADER)[0] ?? '';
            $expectedSig = 'sha256=' . hash_hmac('sha256', $request->body(), $rotatedSecret);

            return $deliveryIdHeader === $latestDelivery->idempotency_key
                && hash_equals($expectedSig, $sigHeader);
        });
    }

    public function test_ssrf_url_validation_blocks_private_loopback_metadata_and_non_http_schemes_on_save_and_dispatch(): void
    {
        Http::fake();

        $blockedUrls = [
            'http://127.0.0.1:8080/hook',
            'http://localhost/admin',
            'http://169.254.169.254/latest/meta-data/',
            'http://metadata.google.internal/computeMetadata/v1/',
            'http://10.0.0.5/internal',
            'http://192.168.1.50/hook',
            'http://172.16.0.10/hook',
            'http://100.64.0.1/cgnat',
            'http://[::1]/loopback',
            'ftp://hooks.example.com/file',
            'file:///etc/passwd',
        ];

        // 1. Blocked on save via API
        foreach ($blockedUrls as $badUrl) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/notification-channels', [
                    'name' => 'SSRF Attempt',
                    'driver' => 'webhook',
                    'config' => ['webhook_url' => $badUrl],
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['config.webhook_url']);
        }

        // 2. Blocked on DNS rebinding / private DNS resolution
        ExternalNotificationService::setDnsResolver(static fn () => ['169.254.169.254']);
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/notification-channels', [
                'name' => 'DNS Rebind Attempt',
                'driver' => 'webhook',
                'config' => ['webhook_url' => 'https://rebind.evil.test/hook'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['config.webhook_url']);

        // 3. Blocked at dispatch time even if a malicious URL already exists in the DB
        ExternalNotificationService::setDnsResolver(null);
        $channel = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Pre-existing Internal Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'http://169.254.169.254/latest/meta-data/'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $service = app(ExternalNotificationService::class);
        $result = $service->sendToChannel($channel, [
            'title' => 'SSRF Dispatch Test',
            'message' => 'Should never be sent',
            'level' => 'warning',
            'category' => 'security',
        ]);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('SSRF blocked', (string) $result['error']);
        Http::assertNothingSent();

        // Blocked attempt is still logged in delivery ledger
        $this->assertDatabaseHas('notification_channel_deliveries', [
            'notification_channel_id' => $channel->id,
            'status' => 'failed',
            'event_category' => 'security',
        ]);
    }

    public function test_delivery_ledger_listing_and_replay(): void
    {
        ExternalNotificationService::setDnsResolver(static fn () => ['93.184.216.34']);

        Http::fakeSequence('https://hooks.example.com/*')
            ->push('Gateway Timeout', 504)
            ->push(['ok' => true], 200);

        $channel = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Ops Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/ops'],
            'signing_secret' => NotificationChannel::generateSigningSecret(),
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        // Initial delivery fails with 504
        $service = app(ExternalNotificationService::class);
        $first = $service->sendToChannel($channel, [
            'title' => 'Camera Offline',
            'message' => 'Gate 2 lost heartbeat',
            'level' => 'error',
            'category' => 'device',
        ]);

        $this->assertFalse($first['ok']);
        $this->assertSame(504, $first['status_code']);
        $this->assertNotNull($first['delivery_id']);

        // List deliveries via API
        $listRes = $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/notification-channels/{$channel->id}/deliveries");

        $listRes->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $first['delivery_id'])
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.status_code', 504)
            ->assertJsonPath('data.0.event_category', 'device');

        // Replay the failed delivery -> succeeds with 200 and resets consecutive_failures to 0
        $replayRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channel->id}/deliveries/{$first['delivery_id']}/replay");

        $replayRes->assertOk()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.status_code', 200)
            ->assertJsonPath('channel.consecutive_failures', 0);

        $this->assertSame(2, NotificationChannelDelivery::where('notification_channel_id', $channel->id)->count());
    }

    public function test_circuit_breaker_auto_pauses_after_10_consecutive_failures_and_resets_on_success(): void
    {
        ExternalNotificationService::setDnsResolver(static fn () => ['93.184.216.34']);

        $channel = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Flaky Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/flaky'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $service = app(ExternalNotificationService::class);
        $payload = [
            'title' => 'Heartbeat Alert',
            'message' => 'Testing circuit breaker',
            'level' => 'warning',
            'category' => 'device',
        ];

        // 4 failures followed by 1 success resets consecutive_failures to 0
        Http::fake([
            'https://hooks.example.com/flaky' => Http::sequence()
                ->push('err', 500)
                ->push('err', 500)
                ->push('err', 500)
                ->push('err', 500)
                ->push('ok', 200),
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $service->sendToChannel($channel->fresh(), $payload);
        }
        $this->assertSame(4, $channel->fresh()->consecutive_failures);
        $this->assertTrue($channel->fresh()->is_active);

        $service->sendToChannel($channel->fresh(), $payload);
        $this->assertSame(0, $channel->fresh()->consecutive_failures);
        $this->assertTrue($channel->fresh()->is_active);

        // Now 10 consecutive failures trip the circuit breaker and auto-pause the channel
        Http::fake([
            'https://hooks.example.com/flaky' => Http::response('Service Unavailable', 503),
        ]);

        for ($i = 1; $i <= 9; $i++) {
            $res = $service->sendToChannel($channel->fresh(), $payload);
            $this->assertFalse($res['circuit_breaker_tripped']);
            $this->assertTrue($channel->fresh()->is_active);
            $this->assertSame($i, $channel->fresh()->consecutive_failures);
        }

        $tenth = $service->sendToChannel($channel->fresh(), $payload);
        $this->assertTrue($tenth['circuit_breaker_tripped']);

        $paused = $channel->fresh();
        $this->assertFalse($paused->is_active);
        $this->assertSame(10, $paused->consecutive_failures);
        $this->assertTrue($paused->toSafeArray()['circuit_breaker_tripped']);

        // Re-enabling via PUT resets consecutive_failures to 0
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/notification-channels/{$channel->id}", ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.consecutive_failures', 0)
            ->assertJsonPath('data.circuit_breaker_tripped', false);
    }

    public function test_cross_tenant_idor_protection_on_notification_channel_endpoints(): void
    {
        ExternalNotificationService::setDnsResolver(static fn () => ['93.184.216.34']);

        $channelA = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Channel',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/alpha'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $channelB = NotificationChannel::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Beta Channel',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/beta'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $deliveryB = NotificationChannelDelivery::create([
            'notification_channel_id' => $channelB->id,
            'idempotency_key' => 'del-beta-001',
            'event_category' => 'security',
            'payload' => ['title' => 'Beta Secret Alert', 'message' => 'Confidential'],
            'status_code' => 200,
            'duration_ms' => 45,
            'status' => 'sent',
            'created_at' => now(),
        ]);

        // Index for Admin A only returns Alpha Channel (never Beta Channel)
        $indexA = $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/notification-channels')
            ->assertOk();
        $ids = collect($indexA->json('data'))->pluck('id')->all();
        $this->assertContains($channelA->id, $ids);
        $this->assertNotContains($channelB->id, $ids);

        // Admin A gets 403 on every mutating/sensitive endpoint targeting Org B's channel
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/notification-channels/{$channelB->id}", ['name' => 'Hijacked'])
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->deleteJson("/api/notification-channels/{$channelB->id}")
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelB->id}/test")
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/notification-channels/{$channelB->id}/deliveries")
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelB->id}/deliveries/{$deliveryB->id}/replay")
            ->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelB->id}/rotate-secret")
            ->assertStatus(403);

        // Cross-channel delivery IDOR: Admin A passes their own channelA ID with Org B's delivery ID -> 404
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/notification-channels/{$channelA->id}/deliveries/{$deliveryB->id}/replay")
            ->assertStatus(404);
    }

    public function test_tenant_scoped_dispatch_prevents_cross_tenant_alert_leakage(): void
    {
        Queue::fake([SendExternalNotificationJob::class]);

        $channelA = NotificationChannel::create([
            'organization_id' => $this->orgA->id,
            'name' => 'Alpha Security Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/alpha'],
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);

        $channelB = NotificationChannel::create([
            'organization_id' => $this->orgB->id,
            'name' => 'Beta Security Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/beta'],
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);

        $globalChannel = NotificationChannel::create([
            'organization_id' => null,
            'name' => 'Global NOC Webhook',
            'driver' => 'webhook',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.example.com/global'],
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);

        // Dispatch scoped to Org A -> only Org A + Global receive the job, NOT Org B
        $count = ExternalNotificationService::dispatchForNotification(
            'Stranger at Alpha Gate',
            'Unregistered individual detected.',
            'warning',
            'security',
            null,
            ['device_id' => 'CAM-ALPHA-1'],
            $this->orgA->id
        );

        $this->assertSame(2, $count);

        Queue::assertPushed(SendExternalNotificationJob::class, fn ($job) => $job->channelId === $channelA->id);
        Queue::assertPushed(SendExternalNotificationJob::class, fn ($job) => $job->channelId === $globalChannel->id);
        Queue::assertNotPushed(SendExternalNotificationJob::class, fn ($job) => $job->channelId === $channelB->id);
    }
}
