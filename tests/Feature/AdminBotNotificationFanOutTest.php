<?php

namespace Tests\Feature;

use App\Jobs\SendAdminBotNotificationJob;
use App\Models\AuditLog;
use App\Models\BotIntegration;
use App\Models\NotificationChannel;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotPlatformDriver;
use App\Services\Bots\BotVerificationService;
use App\Services\Bots\DeliveryResult;
use App\Services\Bots\InboundMessage;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminBotNotificationFanOutTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $hrManager;

    private User $security;

    private User $employee;

    /** @var array<int, array{platform: string, integration: BotIntegration, subscription: UserBotSubscription, payload: AlertPayload}> */
    private array $sentDeliveries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->superAdmin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->hrManager = User::where('email', 'hr@camera.hub')->firstOrFail();
        $this->security = User::where('email', 'security@camera.hub')->firstOrFail();
        $this->employee = User::where('email', 'employee@camera.hub')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Org Admin',
            'email' => 'org-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $this->superAdmin->organization_id,
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        config(['bots.public_base_url' => 'https://hub.example.test']);
    }

    public function test_notify_admins_fans_out_to_verified_subscribers_respecting_filters_and_preserves_external_channels(): void
    {
        Http::fake([
            'https://discord.com/api/webhooks/*' => Http::response('', 204),
        ]);

        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        // Shared webhook channel still works alongside personal bot DMs
        NotificationChannel::create([
            'organization_id' => $this->superAdmin->organization_id,
            'name' => 'Shared Ops Discord',
            'driver' => 'discord',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://discord.com/api/webhooks/100/shared'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);

        $superSubTg = $this->createSubscription($this->superAdmin, 'telegram', 'tg-super', [
            'categories' => ['all'],
            'min_level' => 'info',
        ]);
        $superSubDc = $this->createSubscription($this->superAdmin, 'discord', 'dc-super', [
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);
        $adminSub = $this->createSubscription($this->admin, 'telegram', 'tg-admin', [
            'categories' => ['security'],
            'min_level' => 'critical', // Should skip warning
        ]);

        $notifiedCount = NotificationService::notifyAdmins(
            'Stranger Detected at Gate 1',
            'Unregistered person detected on Gate 1 camera.',
            'warning',
            'security',
            '#alerts',
            ['device_id' => 'CAM-01']
        );

        $this->assertGreaterThanOrEqual(2, $notifiedCount);

        // Shared ExternalNotificationService webhook was also triggered
        Http::assertSentCount(1);

        // Super-admin received both Telegram and Discord DMs; admin (min_level=critical) skipped
        $this->assertCount(2, $this->sentDeliveries);
        $deliveredSubIds = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertContains($superSubTg->id, $deliveredSubIds);
        $this->assertContains($superSubDc->id, $deliveredSubIds);
        $this->assertNotContains($adminSub->id, $deliveredSubIds);

        $superSubTg->refresh();
        $this->assertSame('sent', $superSubTg->last_delivery_status);
        $this->assertNotNull($superSubTg->last_notified_at);
        $this->assertNull($superSubTg->last_delivery_error);
    }

    public function test_role_category_scoping_and_targeted_role_filtering(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $superSub = $this->createSubscription($this->superAdmin, 'telegram', 'tg-super');
        $adminSub = $this->createSubscription($this->admin, 'telegram', 'tg-admin');
        $hrSub = $this->createSubscription($this->hrManager, 'telegram', 'tg-hr');
        $secSub = $this->createSubscription($this->security, 'telegram', 'tg-sec');

        // 1. Admin security alert -> super-admin, admin, and security receive it; hr-manager does NOT
        NotificationService::notifyAdmins(
            'Door Forced Open',
            'Main gate tamper alarm triggered.',
            'warning',
            'security'
        );

        $subIds1 = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertEqualsCanonicalizing([$superSub->id, $adminSub->id, $secSub->id], $subIds1);

        // 2. Admin leave alert -> super-admin, admin, and hr-manager receive it; security does NOT
        $this->sentDeliveries = [];
        NotificationService::notifyAdmins(
            'Leave Request Pending',
            'An employee submitted a leave request.',
            'info',
            'leave'
        );

        $subIds2 = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertEqualsCanonicalizing([$superSub->id, $adminSub->id, $hrSub->id], $subIds2);

        // 3. Targeted notifyRoles(['hr-manager'], ..., 'attendance') without admin -> ONLY hr-manager receives it
        $this->sentDeliveries = [];
        NotificationService::notifyRoles(
            ['hr-manager'],
            'Late Attendance Summary',
            '3 employees clocked in late.',
            'info',
            'attendance',
            '/attendance'
        );

        $subIds3 = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertSame([$hrSub->id], $subIds3);

        // 4. Targeted notifyRoles(['security'], ..., 'device') without admin -> ONLY security receives it
        $this->sentDeliveries = [];
        NotificationService::notifyRoles(
            ['security'],
            'Camera Offline',
            'Gate 2 camera lost heartbeat.',
            'error',
            'device',
            '#devices'
        );

        $subIds4 = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertSame([$secSub->id], $subIds4);

        // 5. Security user cannot receive 'system' even via notifyAdmins
        $this->sentDeliveries = [];
        NotificationService::notifyAdmins(
            'System Backup Completed',
            'Nightly backup finished.',
            'info',
            'system'
        );

        $subIds5 = array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries);
        $this->assertEqualsCanonicalizing([$superSub->id, $adminSub->id], $subIds5);

        // 6. Non-eligible role notification (employee) triggers zero bot DMs
        $this->sentDeliveries = [];
        NotificationService::notifyRoles(
            ['employee'],
            'Employee Notice',
            'Policy updated.',
            'info',
            'leave'
        );
        $this->assertCount(0, $this->sentDeliveries);
    }

    public function test_user_with_multiple_eligible_roles_receives_union_of_allowed_categories(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $this->hrManager->assignRole('security');
        $dualSub = $this->createSubscription($this->hrManager, 'telegram', 'tg-dual');

        NotificationService::notifyAdmins('Leave Alert', 'Leave message.', 'info', 'leave');
        NotificationService::notifyAdmins('Security Alert', 'Security message.', 'warning', 'security');
        NotificationService::notifyAdmins('System Alert', 'System message.', 'info', 'system');

        $this->assertCount(2, $this->sentDeliveries);
        $this->assertSame(['leave', 'security'], array_map(fn ($d) => $d['payload']->category, $this->sentDeliveries));
        $this->assertSame([$dualSub->id, $dualSub->id], array_map(fn ($d) => $d['subscription']->id, $this->sentDeliveries));
    }

    public function test_muted_subscription_suppresses_non_critical_alerts_but_critical_bypasses_mute(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $sub = $this->createSubscription($this->superAdmin, 'telegram', 'tg-muted', [
            'muted_until' => now()->addHours(4),
        ]);

        NotificationService::notifyAdmins('Info Alert', 'Muted info.', 'info', 'security');
        NotificationService::notifyAdmins('Warning Alert', 'Muted warning.', 'warning', 'security');
        NotificationService::notifyAdmins('Error Alert', 'Muted error.', 'error', 'security');
        $this->assertCount(0, $this->sentDeliveries);

        NotificationService::notifyAdmins('Critical Breach', 'Emergency override.', 'critical', 'security');
        $this->assertCount(1, $this->sentDeliveries);
        $this->assertSame('critical', $this->sentDeliveries[0]['payload']->level);
        $this->assertSame($sub->id, $this->sentDeliveries[0]['subscription']->id);
    }

    public function test_payload_strips_pii_biometrics_and_images_and_normalizes_hub_url(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $this->createSubscription($this->superAdmin, 'telegram', 'tg-sanitized');

        NotificationService::notifyAdmins(
            'Stranger Alert',
            'Stranger captured on camera.',
            'warning',
            'security',
            '#alerts',
            [
                'device_id' => 'CAM-01',
                'ID_CARD' => '99887766',
                'tel_num' => '+639171234567',
                'address' => '123 Private St',
                'phone' => '555-0199',
                'password' => 'super-secret-pw',
                'api_token' => 'tok-123',
                'webhook_secret' => 'sec-123',
                'Photo_Base64' => 'data:image/jpeg;base64,/9j/4AAQ',
                'photo_path' => '/var/app/photos/1.jpg',
                'face_template' => 'biometric-vec',
                'biometric_template' => 'bio-vec',
                'snap_pic_url' => 'https://hub.example.test/media/snap.jpg',
                'scene_pic_url' => 'https://hub.example.test/media/scene.jpg',
                'sanppic' => 'https://hub.example.test/media/sanp.jpg',
                'scenepic' => 'https://hub.example.test/media/scenepic.jpg',
                'pic' => 'pic.jpg',
                'scene' => 'scene.jpg',
                'nested_array' => ['foo' => 'bar'],
                'nested_object' => (object) ['x' => 1],
            ]
        );

        $this->assertCount(1, $this->sentDeliveries);
        $payload = $this->sentDeliveries[0]['payload'];

        $this->assertSame(['device_id' => 'CAM-01'], $payload->meta);
        $this->assertSame('https://hub.example.test/#alerts', $payload->hubUrl);

        $formatted = $payload->formattedText();
        $this->assertStringContainsString('🔗 Open in Hub: https://hub.example.test/#alerts', $formatted);
        $this->assertStringNotContainsString('99887766', $formatted);
        $this->assertStringNotContainsString('super-secret-pw', $formatted);
        $this->assertStringNotContainsString('snap.jpg', $formatted);
        $this->assertStringNotContainsString('biometric-vec', $formatted);

        // Verify additional hub URL normalization cases
        $this->assertSame('https://other.example/path', AdminBotNotificationService::resolveHubUrl('https://other.example/path'));
        $this->assertSame('https://hub.example.test/visitors/42', AdminBotNotificationService::resolveHubUrl('/visitors/42'));
        $this->assertSame('https://hub.example.test/', AdminBotNotificationService::resolveHubUrl(null));
        $this->assertSame('https://hub.example.test/', AdminBotNotificationService::resolveHubUrl('relative-without-slash'));
    }

    public function test_dispatch_revokes_subscriptions_for_inactive_or_demoted_users_bypassing_observers(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $inactiveSub = $this->createSubscription($this->admin, 'telegram', 'tg-inactive');
        $demotedSub = $this->createSubscription($this->security, 'telegram', 'tg-demoted');

        // Bypass Eloquent observers/hooks via query builder to simulate stale DB state
        DB::table('users')->where('id', $this->admin->id)->update(['is_active' => false]);
        $employeeRole = Role::where('slug', 'employee')->firstOrFail();
        DB::table('user_role')->where('user_id', $this->security->id)->update(['role_id' => $employeeRole->id]);

        $dispatched = AdminBotNotificationService::dispatchForNotification(
            'Security Warning',
            'Test continuous auth.',
            'warning',
            'security'
        );

        $this->assertSame(0, $dispatched);
        $this->assertCount(0, $this->sentDeliveries);

        $inactiveSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $inactiveSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $inactiveSub->revoked_reason);

        $demotedSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $demotedSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $demotedSub->revoked_reason);

        $this->assertGreaterThanOrEqual(2, AuditLog::where('action', 'bot.revoked')->count());
    }

    public function test_job_revalidates_authorization_before_sending_and_revokes_if_changed_after_enqueue(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);
        $this->bindFakeDrivers();

        $inactiveSub = $this->createSubscription($this->admin, 'telegram', 'tg-job-inactive');
        $demotedSub = $this->createSubscription($this->security, 'telegram', 'tg-job-demoted');

        // Fake queue to capture jobs while users are still active & eligible
        Queue::fake();

        $dispatched = AdminBotNotificationService::dispatchForNotification(
            'Queued Alert',
            'Will be checked again in job.',
            'warning',
            'security'
        );
        $this->assertSame(2, $dispatched);

        Queue::assertPushedOn('bot-notifications', SendAdminBotNotificationJob::class);
        Queue::assertCount(2);

        // Now revoke eligibility in DB before the queued jobs run
        DB::table('users')->where('id', $this->admin->id)->update(['is_active' => false]);
        $employeeRole = Role::where('slug', 'employee')->firstOrFail();
        DB::table('user_role')->where('user_id', $this->security->id)->update(['role_id' => $employeeRole->id]);

        $verificationService = app(BotVerificationService::class);
        $driverManager = app(BotDriverManager::class);

        $payload = [
            'title' => 'Queued Alert',
            'message' => 'Will be checked again in job.',
            'level' => 'warning',
            'category' => 'security',
            'hub_url' => 'https://hub.example.test/#alerts',
            'meta' => [],
        ];

        (new SendAdminBotNotificationJob($inactiveSub->id, $payload, 'telegram'))
            ->handle($verificationService, $driverManager);
        (new SendAdminBotNotificationJob($demotedSub->id, $payload, 'telegram'))
            ->handle($verificationService, $driverManager);

        $this->assertCount(0, $this->sentDeliveries);

        $inactiveSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $inactiveSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $inactiveSub->revoked_reason);

        $demotedSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $demotedSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $demotedSub->revoked_reason);
    }

    public function test_blocked_bot_revokes_subscription_without_retrying_and_persists_resolved_chat_id(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id);

        $blockedSub = $this->createSubscription($this->superAdmin, 'telegram', 'tg-blocked');
        $discordSub = $this->createSubscription($this->admin, 'discord', 'dc-resolve', [
            'platform_chat_id' => null,
        ]);

        $this->bindFakeDrivers(function (string $platform, BotIntegration $integration, UserBotSubscription $sub, AlertPayload $payload): DeliveryResult {
            if ($platform === 'telegram') {
                return new DeliveryResult(
                    ok: false,
                    statusCode: 403,
                    error: 'Forbidden: bot was blocked by the user',
                    blockedBot: true
                );
            }

            return new DeliveryResult(
                ok: true,
                statusCode: 200,
                resolvedChatId: 'discord-dm-9988'
            );
        });

        $dispatched = AdminBotNotificationService::dispatchForNotification(
            'Security Test',
            'Checking blocked bot and chat resolution.',
            'warning',
            'security'
        );
        $this->assertSame(2, $dispatched);

        $blockedSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $blockedSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_BLOCKED_BOT, $blockedSub->revoked_reason);
        $this->assertSame('failed', $blockedSub->last_delivery_status);
        $this->assertStringContainsString('blocked', (string) $blockedSub->last_delivery_error);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.revoked',
        ]);

        $discordSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_ACTIVE, $discordSub->status);
        $this->assertSame('discord-dm-9988', $discordSub->platform_chat_id);
        $this->assertSame('sent', $discordSub->last_delivery_status);
        $this->assertNotNull($discordSub->last_notified_at);
        $this->assertNull($discordSub->last_delivery_error);
    }

    public function test_viber_disabled_by_default_and_rate_limit_middleware_and_async_release(): void
    {
        $this->seedIntegrations($this->superAdmin->organization_id, viberActive: false);
        $this->bindFakeDrivers();

        // Viber subscription exists, but integration is_active = false -> skipped
        $viberSub = $this->createSubscription($this->superAdmin, 'viber', 'vb-1');
        $dispatched = AdminBotNotificationService::dispatchForNotification(
            'Viber Disabled',
            'Should not dispatch when viber integration is inactive.',
            'info',
            'security'
        );
        $this->assertSame(0, $dispatched);
        $this->assertCount(0, $this->sentDeliveries);

        // Activate Viber integration, disable via config flag -> still skipped
        BotIntegration::where('platform', 'viber')->update(['is_active' => true]);
        config(['bots.viber.enabled' => false]);
        $dispatched2 = AdminBotNotificationService::dispatchForNotification(
            'Viber Config Disabled',
            'Should not dispatch when bots.viber.enabled is false.',
            'info',
            'security'
        );
        $this->assertSame(0, $dispatched2);

        // Middleware check: sync vs async queue
        $job = new SendAdminBotNotificationJob($viberSub->id, ['title' => 'T', 'message' => 'M'], 'viber');
        $this->assertSame([], $job->middleware());

        config(['queue.default' => 'redis']);
        $middleware = $job->middleware();
        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(RateLimited::class, $middleware[0]);
        $this->assertSame(3, $job->maxExceptions);
        $this->assertSame([10, 30, 90], $job->backoff);

        // Async 429 release behavior
        config(['bots.viber.enabled' => true]);
        $this->bindFakeDrivers(fn () => new DeliveryResult(
            ok: false,
            statusCode: 429,
            error: 'Too Many Requests',
            retryAfterSeconds: 15
        ));

        $mockQueueJob = $this->createMock(QueueJobContract::class);
        $mockQueueJob->method('getConnectionName')->willReturn('redis');
        $mockQueueJob->expects($this->once())->method('release')->with(15);

        $asyncJob = new SendAdminBotNotificationJob($viberSub->id, [
            'title' => 'Rate Limited Alert',
            'message' => 'Retry later.',
            'level' => 'warning',
            'category' => 'security',
        ], 'viber');
        $asyncJob->setJob($mockQueueJob);
        $asyncJob->handle(app(BotVerificationService::class), app(BotDriverManager::class));

        $viberSub->refresh();
        $this->assertSame('failed', $viberSub->last_delivery_status);
        $this->assertSame('Too Many Requests', $viberSub->last_delivery_error);
        $this->assertSame(UserBotSubscription::STATUS_ACTIVE, $viberSub->status);
    }

    private function seedIntegrations(?int $orgId, bool $viberActive = true): void
    {
        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'HubTgBot',
            'credentials' => [
                'bot_token' => '12345:tg-token',
                'webhook_secret' => 'tg-secret',
            ],
        ]);

        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'discord',
            'is_active' => true,
            'bot_username' => 'HubDiscordBot',
            'credentials' => [
                'application_id' => '999999',
                'public_key' => str_repeat('a', 64),
                'bot_token' => 'dc-token',
            ],
        ]);

        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'viber',
            'is_active' => $viberActive,
            'bot_username' => 'HubViberBot',
            'credentials' => [
                'auth_token' => 'viber-auth-token',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSubscription(User $user, string $platform, string $platformUserId, array $overrides = []): UserBotSubscription
    {
        return UserBotSubscription::create(array_merge([
            'user_id' => $user->id,
            'platform' => $platform,
            'platform_user_id' => $platformUserId,
            'platform_chat_id' => $platformUserId,
            'platform_username' => 'user_' . $platformUserId,
            'status' => UserBotSubscription::STATUS_ACTIVE,
            'categories' => ['all'],
            'min_level' => 'info',
            'verified_at' => now(),
        ], $overrides));
    }

    private function bindFakeDrivers(?callable $customCallback = null): void
    {
        $sentRef = &$this->sentDeliveries;

        foreach (['telegram', 'discord', 'viber'] as $platform) {
            $bindingKey = "test.fake.{$platform}.driver";

            $driver = new class($platform, $sentRef, $customCallback) implements BotPlatformDriver
            {
                /** @var array<int, mixed> */
                private array $sentRef;

                private mixed $callback;

                public function __construct(
                    private readonly string $platformName,
                    array &$sentRef,
                    ?callable $callback
                ) {
                    $this->sentRef = &$sentRef;
                    $this->callback = $callback;
                }

                public function platform(): string
                {
                    return $this->platformName;
                }

                public function verifyRequest(Request $request, BotIntegration $integration): bool
                {
                    return true;
                }

                public function parseInbound(Request $request): InboundMessage
                {
                    return new InboundMessage($this->platformName, '1', '1', 'user', '/help', 'help');
                }

                public function reply(BotIntegration $integration, InboundMessage $inbound, string $message): void
                {
                }

                public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult
                {
                    $this->sentRef[] = [
                        'platform' => $this->platformName,
                        'integration' => $integration,
                        'subscription' => $subscription,
                        'payload' => $payload,
                    ];

                    if ($this->callback !== null) {
                        return ($this->callback)($this->platformName, $integration, $subscription, $payload);
                    }

                    return new DeliveryResult(ok: true, statusCode: 200);
                }

                public function registerWebhook(BotIntegration $integration): void
                {
                }
            };

            $this->app->bind($bindingKey, fn () => $driver);
            config(["bots.drivers.{$platform}" => $bindingKey]);
        }
    }
}
