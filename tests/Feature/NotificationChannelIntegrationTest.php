<?php

namespace Tests\Feature;

use App\Models\NotificationChannel;
use App\Models\User;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationChannelIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->employee = User::where('email', 'employee@camera.hub')->firstOrFail();
    }

    public function test_admin_can_crud_discord_and_telegram_channels_with_secret_masking(): void
    {
        $discordRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/notification-channels', [
                'name' => 'Security Discord',
                'driver' => 'discord',
                'min_level' => 'warning',
                'categories' => ['security', 'device'],
                'config' => [
                    'webhook_url' => 'https://discord.com/api/webhooks/123456789/super-secret-token-xyz',
                    'username' => 'Camera Watch',
                ],
            ]);

        $discordRes->assertCreated()
            ->assertJsonPath('data.driver', 'discord')
            ->assertJsonPath('data.config.has_webhook_url', true);

        // Ensure raw secret is never returned in API response
        $this->assertStringNotContainsString('super-secret-token-xyz', $discordRes->getContent());

        $channelId = $discordRes->json('data.id');

        // Updating without resending webhook_url preserves the encrypted secret
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/notification-channels/{$channelId}", [
                'name' => 'Security Discord Updated',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Security Discord Updated')
            ->assertJsonPath('data.is_active', false);

        $stored = NotificationChannel::findOrFail($channelId);
        $this->assertSame(
            'https://discord.com/api/webhooks/123456789/super-secret-token-xyz',
            $stored->config['webhook_url']
        );

        // Non-admin gets 403
        $this->actingAs($this->employee, 'sanctum')
            ->postJson('/api/notification-channels', [
                'name' => 'Unauthorized',
                'driver' => 'telegram',
                'config' => ['bot_token' => 'abc', 'chat_id' => '123'],
            ])
            ->assertStatus(403);
    }

    public function test_discord_and_telegram_live_test_delivery(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
            'https://api.telegram.org/bot*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 99]], 200),
        ]);

        $discord = NotificationChannel::create([
            'organization_id' => $this->admin->organization_id,
            'name' => 'Ops Discord',
            'driver' => 'discord',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://discord.com/api/webhooks/111/secret'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $telegram = NotificationChannel::create([
            'organization_id' => $this->admin->organization_id,
            'name' => 'Ops Telegram',
            'driver' => 'telegram',
            'is_active' => true,
            'config' => ['bot_token' => '999:tg-secret', 'chat_id' => '-100123456', 'thread_id' => '7'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/notification-channels/{$discord->id}/test")
            ->assertOk()
            ->assertJsonPath('data.last_status', 'sent');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/notification-channels/{$telegram->id}/test")
            ->assertOk()
            ->assertJsonPath('data.last_status', 'sent');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'discord.com/api/webhooks/111/secret')
            && isset($req['embeds'][0]['title']));

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot999:tg-secret/sendMessage')
            && $req['chat_id'] === '-100123456'
            && $req['message_thread_id'] === 7
            && $req['parse_mode'] === 'HTML');
    }

    public function test_notify_admins_fans_out_to_matching_channels_and_respects_filters(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
            'https://api.telegram.org/bot*/sendMessage' => Http::response(['ok' => true], 200),
        ]);

        // Matches security + warning/above
        NotificationChannel::create([
            'organization_id' => $this->admin->organization_id,
            'name' => 'Security Discord',
            'driver' => 'discord',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://discord.com/api/webhooks/222/sec'],
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);

        // Only critical -> should NOT fire for warning
        NotificationChannel::create([
            'organization_id' => $this->admin->organization_id,
            'name' => 'Critical Telegram',
            'driver' => 'telegram',
            'is_active' => true,
            'config' => ['bot_token' => '555:crit', 'chat_id' => '12345'],
            'categories' => ['all'],
            'min_level' => 'critical',
        ]);

        NotificationService::notifyAdmins(
            'Stranger Detected at Gate 1',
            'Unregistered person detected on Gate 1 camera.',
            'warning',
            'security',
            null,
            ['device_id' => 'CAM-01']
        );

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'discord.com/api/webhooks/222/sec')
            && str_contains($req['embeds'][0]['title'], 'Stranger Detected at Gate 1'));
    }
}
