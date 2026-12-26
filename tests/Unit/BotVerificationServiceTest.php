<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use App\Models\BotIntegration;
use App\Models\BotVerificationToken;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotPlatformDriver;
use App\Services\Bots\BotVerificationService;
use App\Services\Bots\DeliveryResult;
use App\Services\Bots\InboundMessage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Tests\TestCase;

class BotVerificationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $disableAutoAuth = true;

    private BotVerificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(BotVerificationService::class);
    }

    public function test_issue_code_generates_unambiguous_format_stores_sha256_and_invalidates_prior_tokens(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();

        BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => '@PinnacleHubBot',
            'credentials' => [
                'bot_token' => '123456:ABC-DEF1234ghIkl-zyx57W2v1u123ew11',
                'webhook_secret' => 'tg-webhook-secret-token',
            ],
        ]);

        $first = $this->service->issueCode($admin, 'telegram', '127.0.0.1');

        $this->assertMatchesRegularExpression(
            '/^HUB-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{4}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{2}$/',
            $first['code']
        );
        $this->assertSame('telegram', $first['platform']);
        $this->assertSame(600, $first['ttl_seconds']);
        $this->assertSame('https://t.me/PinnacleHubBot?start=' . $first['code'], $first['deep_link']);

        $firstToken = BotVerificationToken::where('user_id', $admin->id)->firstOrFail();
        $this->assertSame(hash('sha256', $first['code']), $firstToken->token_hash);
        $this->assertNotSame($first['code'], $firstToken->token_hash);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.code_issued',
            'user_id' => null, // CLI/service call without Auth::user()
        ]);

        // Issuing a second code invalidates the first unconsumed token
        $second = $this->service->issueCode($admin, 'telegram', '127.0.0.1');
        $this->assertNotSame($first['code'], $second['code']);
        $this->assertNull(BotVerificationToken::where('token_hash', hash('sha256', $first['code']))->first());
        $this->assertNotNull(BotVerificationToken::where('token_hash', hash('sha256', $second['code']))->first());
    }

    public function test_ineligible_roles_and_inactive_users_cannot_issue_codes(): void
    {
        $employee = User::where('email', 'employee@camera.hub')->firstOrFail();
        $receptionist = User::where('email', 'reception@camera.hub')->firstOrFail();
        $manager = User::where('email', 'manager@camera.hub')->firstOrFail();
        $hr = User::where('email', 'hr@camera.hub')->firstOrFail();
        $security = User::where('email', 'security@camera.hub')->firstOrFail();

        foreach ([$employee, $receptionist, $manager] as $ineligible) {
            $thrown = false;
            try {
                $this->service->issueCode($ineligible, 'telegram');
            } catch (AuthorizationException) {
                $thrown = true;
            }
            $this->assertTrue($thrown, "Expected AuthorizationException for {$ineligible->email}");
        }

        // Inactive admin cannot issue codes
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $admin->forceFill(['is_active' => false])->save();

        $this->expectException(AuthorizationException::class);
        try {
            $this->service->issueCode($admin, 'telegram');
        } finally {
            // Eligible non-super-admin roles succeed
            $hrCode = $this->service->issueCode($hr, 'discord');
            $secCode = $this->service->issueCode($security, 'viber');
            $this->assertStringStartsWith('HUB-', $hrCode['code']);
            $this->assertStringStartsWith('HUB-', $secCode['code']);
        }
    }

    public function test_verify_code_enforces_single_use_ttl_and_platform_binding(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $issued = $this->service->issueCode($admin, 'telegram');

        // Wrong platform rejected
        $wrongPlatform = $this->service->verifyCode('discord', 'disc-user-1', $issued['code']);
        $this->assertFalse($wrongPlatform['ok']);
        $this->assertSame('platform_mismatch', $wrongPlatform['reason']);
        $this->assertNull($wrongPlatform['subscription']);

        // Correct platform succeeds (lowercase input should normalize cleanly)
        $ok = $this->service->verifyCode(
            'telegram',
            'tg-user-100',
            strtolower($issued['code']),
            'tg-chat-100',
            'admin_tg'
        );
        $this->assertTrue($ok['ok']);
        $this->assertInstanceOf(UserBotSubscription::class, $ok['subscription']);
        $this->assertSame('active', $ok['subscription']->status);
        $this->assertSame('tg-chat-100', $ok['subscription']->platform_chat_id);

        // Reusing same code fails
        $reused = $this->service->verifyCode('telegram', 'tg-user-100', $issued['code']);
        $this->assertFalse($reused['ok']);
        $this->assertSame('already_used', $reused['reason']);

        // Expired code fails
        $expiredIssue = $this->service->issueCode($admin, 'discord');
        BotVerificationToken::where('token_hash', hash('sha256', $expiredIssue['code']))
            ->update(['expires_at' => now()->subMinute()]);

        $expired = $this->service->verifyCode('discord', 'disc-user-2', $expiredIssue['code']);
        $this->assertFalse($expired['ok']);
        $this->assertSame('expired', $expired['reason']);

        $this->assertGreaterThanOrEqual(3, AuditLog::where('action', 'bot.verify_failed')->count());
        $this->assertSame(1, AuditLog::where('action', 'bot.verified')->count());
    }

    public function test_verify_code_rate_limits_after_five_failed_attempts(): void
    {
        RateLimiter::clear('bot_verify:telegram:attacker-1');

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->service->verifyCode('telegram', 'attacker-1', 'HUB-AAAA-BB');
            $this->assertFalse($res['ok']);
            $this->assertSame('invalid_code', $res['reason']);
        }

        $blocked = $this->service->verifyCode('telegram', 'attacker-1', 'HUB-AAAA-BB');
        $this->assertFalse($blocked['ok']);
        $this->assertSame('rate_limited', $blocked['reason']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.rate_limited',
        ]);
    }

    public function test_multi_platform_linking_and_identity_transfer(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $hr = User::where('email', 'hr@camera.hub')->firstOrFail();

        foreach (['telegram' => 'tg-1', 'discord' => 'dc-1', 'viber' => 'vb-1'] as $platform => $pid) {
            $issued = $this->service->issueCode($admin, $platform);
            $res = $this->service->verifyCode($platform, $pid, $issued['code'], $pid, "user_{$platform}");
            $this->assertTrue($res['ok']);
        }

        $this->assertSame(3, UserBotSubscription::where('user_id', $admin->id)->active()->count());

        // Re-verifying the same telegram platform_user_id with HR user's code transfers ownership
        $hrIssued = $this->service->issueCode($hr, 'telegram');
        $transferred = $this->service->verifyCode('telegram', 'tg-1', $hrIssued['code'], 'tg-1', 'hr_tg');
        $this->assertTrue($transferred['ok']);
        $this->assertSame($hr->id, $transferred['subscription']->user_id);
        $this->assertSame(1, UserBotSubscription::where('platform', 'telegram')->where('platform_user_id', 'tg-1')->count());

        // HR linking a second telegram account revokes the previous telegram subscription for HR
        $hrIssued2 = $this->service->issueCode($hr, 'telegram');
        $secondAccount = $this->service->verifyCode('telegram', 'tg-2', $hrIssued2['code'], 'tg-2', 'hr_tg_2');
        $this->assertTrue($secondAccount['ok']);
        $this->assertSame(
            UserBotSubscription::STATUS_REVOKED,
            UserBotSubscription::where('platform', 'telegram')->where('platform_user_id', 'tg-1')->firstOrFail()->status
        );
    }

    public function test_cross_org_integration_mismatch_rejects_without_consuming_token(): void
    {
        $orgA = Organization::firstOrFail();
        $orgB = Organization::create([
            'name' => 'Second Org',
            'code' => 'SECOND-ORG',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $adminA = User::where('email', 'admin@camera.hub')->firstOrFail();

        $botA = BotIntegration::create([
            'organization_id' => $orgA->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '111:AAA', 'webhook_secret' => 'sec-a'],
        ]);

        $botB = BotIntegration::create([
            'organization_id' => $orgB->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '222:BBB', 'webhook_secret' => 'sec-b'],
        ]);

        $issued = $this->service->issueCode($adminA, 'telegram');

        $mismatch = $this->service->verifyCode('telegram', 'tg-org-check', $issued['code'], 'tg-org-check', 'adminA', $botB);
        $this->assertFalse($mismatch['ok']);
        $this->assertSame('integration_mismatch', $mismatch['reason']);

        // Token must still be unconsumed so Org A's bot can still consume it
        $token = BotVerificationToken::where('token_hash', hash('sha256', $issued['code']))->firstOrFail();
        $this->assertNull($token->consumed_at);

        $match = $this->service->verifyCode('telegram', 'tg-org-check', $issued['code'], 'tg-org-check', 'adminA', $botA);
        $this->assertTrue($match['ok']);
    }

    public function test_continuous_revocation_on_role_removal_sync_roles_and_user_deactivation(): void
    {
        $noticeCalls = [];
        $fakeDriver = $this->createFakeDriver(function (BotIntegration $integration, UserBotSubscription $sub, AlertPayload $payload) use (&$noticeCalls) {
            $noticeCalls[] = $payload->message;

            return new DeliveryResult(ok: true, statusCode: 200);
        });

        $this->app->bind('test.fake.telegram.driver', fn () => $fakeDriver);
        config(['bots.drivers.telegram' => 'test.fake.telegram.driver']);

        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '111:AAA', 'webhook_secret' => 'sec-a'],
        ]);

        // 1. Role removal via syncRoles revokes subscription and sends best-effort notice
        $issued = $this->service->issueCode($admin, 'telegram');
        $res = $this->service->verifyCode('telegram', 'tg-rev-1', $issued['code'], 'tg-rev-1');
        $sub = $res['subscription'];

        $admin->syncRoles(['employee']);
        $sub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $sub->revoked_reason);
        $this->assertCount(1, $noticeCalls);
        $this->assertStringContainsString('revoked', $noticeCalls[0]);

        // 2. Role removal via Eloquent pivot detach() fires UserRole::deleted hook
        $admin->syncRoles(['security']);
        $issued2 = $this->service->issueCode($admin, 'telegram');
        $sub2 = $this->service->verifyCode('telegram', 'tg-rev-1', $issued2['code'], 'tg-rev-1')['subscription'];

        $admin->roles()->detach();
        $sub2->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub2->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $sub2->revoked_reason);

        // 3. Deactivating user fires UserObserver::updated hook
        $admin->syncRoles(['hr-manager']);
        $issued3 = $this->service->issueCode($admin, 'telegram');
        $sub3 = $this->service->verifyCode('telegram', 'tg-rev-1', $issued3['code'], 'tg-rev-1')['subscription'];

        $admin->forceFill(['is_active' => false])->save();
        $sub3->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub3->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $sub3->revoked_reason);
    }

    public function test_allowed_categories_and_subscription_matching_rules(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $hr = User::where('email', 'hr@camera.hub')->firstOrFail();
        $security = User::where('email', 'security@camera.hub')->firstOrFail();

        $this->assertSame(['*'], $this->service->allowedCategoriesForUser($admin));
        $this->assertSame(['leave', 'attendance'], $this->service->allowedCategoriesForUser($hr));
        $this->assertSame(['security', 'device'], $this->service->allowedCategoriesForUser($security));

        // Combined roles yield union
        $hr->assignRole('security');
        $this->assertSame(['leave', 'attendance', 'security', 'device'], $this->service->allowedCategoriesForUser($hr));

        $sub = new UserBotSubscription([
            'status' => UserBotSubscription::STATUS_ACTIVE,
            'categories' => ['security', 'device'],
            'min_level' => 'warning',
            'muted_until' => now()->addHours(2),
        ]);

        $this->assertTrue($sub->isActive());
        $this->assertTrue($sub->isMuted());
        $this->assertFalse($sub->matchesNotification('security', 'info'));
        $this->assertTrue($sub->matchesNotification('security', 'warning'));
        $this->assertTrue($sub->matchesNotification('device', 'critical'));
        $this->assertFalse($sub->matchesNotification('leave', 'critical'));
    }

    public function test_alert_payload_sanitizes_sensitive_keys_and_formats_text(): void
    {
        $payload = new AlertPayload(
            title: 'Stranger Detected at Gate 1',
            message: 'Unregistered person detected on Gate 1 camera.',
            level: 'warning',
            category: 'security',
            hubUrl: 'https://hub.example.com/#alerts',
            meta: [
                'device_id' => 'CAM-01',
                'ID_CARD' => '1234-5678',
                'tel_num' => '09171234567',
                'address' => 'Secret Home',
                'phone' => '555-1234',
                'password' => 'hunter2',
                'bot_token' => 'secret-token',
                'webhook_secret' => 'secret-val',
                'Photo_Base64' => 'data:image/jpeg;base64,AAAA',
                'photo_path' => '/storage/a.jpg',
                'face_template' => 'vec123',
                'biometric_template' => 'bio123',
                'snap_pic_url' => 'https://x/snap.jpg',
                'scene_pic_url' => 'https://x/scene.jpg',
                'sanppic' => 'x',
                'scenepic' => 'y',
                'pic' => 'z',
                'scene' => 'w',
                'nested_array' => ['should_be_skipped'],
                'nested_object' => (object) ['skip' => true],
            ],
            timestamp: '2026-12-20T14:41:00Z'
        );

        $this->assertSame(['device_id' => 'CAM-01'], $payload->meta);

        $text = $payload->formattedText('Asia/Manila');
        $this->assertStringContainsString('Stranger Detected at Gate 1', $text);
        $this->assertStringContainsString('[SECURITY · WARNING] — 2026-12-20 22:41 (Asia/Manila)', $text);
        $this->assertStringContainsString('• Device Id: CAM-01', $text);
        $this->assertStringContainsString('🔗 Open in Hub: https://hub.example.com/#alerts', $text);
        $this->assertStringNotContainsString('hunter2', $text);
        $this->assertStringNotContainsString('1234-5678', $text);
    }

    public function test_bot_integration_org_fallback_viber_disabled_default_and_secret_masking(): void
    {
        $org = Organization::firstOrFail();

        $globalTg = BotIntegration::create([
            'organization_id' => null,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'GlobalBot',
            'credentials' => [
                'bot_token' => 'global-1234567890-secret',
                'webhook_secret' => 'global-webhook-secret',
            ],
        ]);

        // Falls back to global when org integration doesn't exist
        $resolved = BotIntegration::resolveForOrganization($org->id, 'telegram');
        $this->assertSame($globalTg->id, $resolved?->id);

        // Org-specific integration overrides global
        $orgTg = BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'OrgBot',
            'credentials' => [
                'bot_token' => 'org-9876543210-secret',
                'webhook_secret' => 'org-webhook-secret',
            ],
        ]);

        $resolved2 = BotIntegration::resolveForOrganization($org->id, 'telegram');
        $this->assertSame($orgTg->id, $resolved2?->id);

        // Masking never exposes raw secrets
        $safe = $orgTg->toSafeArray();
        $json = json_encode($safe);
        $this->assertStringNotContainsString('org-9876543210-secret', $json);
        $this->assertStringNotContainsString('org-webhook-secret', $json);
        $this->assertTrue($safe['credentials']['has_bot_token']);
        $this->assertTrue($safe['credentials']['has_webhook_secret']);

        // Viber disabled by default (is_active = false and config flag check)
        $viber = BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'viber',
            'credentials' => ['auth_token' => 'viber-secret-token-12345'],
        ]);
        $this->assertFalse($viber->is_active);
        $this->assertTrue($viber->hasRequiredCredentials());

        config(['bots.viber.enabled' => false]);
        $this->assertFalse($viber->hasRequiredCredentials());
    }

    public function test_bot_driver_manager_throws_on_unknown_platform(): void
    {
        $manager = app(BotDriverManager::class);
        $this->expectException(InvalidArgumentException::class);
        $manager->driver('whatsapp');
    }

    public function test_management_api_endpoints_and_authorization_contracts(): void
    {
        $superAdmin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $hr = User::where('email', 'hr@camera.hub')->firstOrFail();
        $employee = User::where('email', 'employee@camera.hub')->firstOrFail();

        // 1. Non-admin cannot view integrations
        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/bots/integrations')
            ->assertStatus(403);

        // 2. Super-admin gets deterministic 3-element placeholder array
        $this->actingAs($superAdmin, 'sanctum')
            ->getJson('/api/bots/integrations')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.platform', 'telegram')
            ->assertJsonPath('data.1.platform', 'discord')
            ->assertJsonPath('data.2.platform', 'viber');

        // 3. Cannot enable integration without required credentials (422)
        $this->actingAs($superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', [
                'is_active' => true,
                'credentials' => ['bot_token' => 'only-token'],
            ])
            ->assertStatus(422);

        // 4. Saving valid credentials masks secrets and preserves secrets on blank update
        $saveRes = $this->actingAs($superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', [
                'is_active' => true,
                'bot_username' => 'HubOpsBot',
                'credentials' => [
                    'bot_token' => '999888:secret-telegram-bot-token',
                    'webhook_secret' => 'super-webhook-secret-123',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.has_credentials', true)
            ->assertJsonPath('data.credentials.has_bot_token', true);

        $this->assertStringNotContainsString('secret-telegram-bot-token', $saveRes->getContent());
        $this->assertStringNotContainsString('super-webhook-secret-123', $saveRes->getContent());

        // Blank credential update keeps existing secrets
        $this->actingAs($superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', [
                'is_active' => true,
                'bot_username' => 'HubOpsBotUpdated',
                'credentials' => [
                    'bot_token' => '',
                    'webhook_secret' => '',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.bot_username', 'HubOpsBotUpdated')
            ->assertJsonPath('data.has_credentials', true);

        $audit = AuditLog::where('action', 'bot.integration_updated')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('secret-telegram-bot-token', json_encode($audit->new_values));

        // 5. Verification code endpoint: hr-manager -> 201, employee -> 403
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/bots/verification-code', ['platform' => 'telegram'])
            ->assertStatus(403);

        $codeRes = $this->actingAs($hr, 'sanctum')
            ->postJson('/api/bots/verification-code', ['platform' => 'telegram'])
            ->assertStatus(201);
        $plainCode = $codeRes->json('data.code');

        // Verify via service and test subscription management endpoints
        $sub = $this->service->verifyCode('telegram', 'hr-tg-99', $plainCode, 'hr-tg-99', 'hr_user')['subscription'];

        // HR user can list own subscription even without settings.view
        $this->actingAs($hr, 'sanctum')
            ->getJson('/api/bots/subscriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Employee cannot view subscriptions
        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/bots/subscriptions')
            ->assertStatus(403);

        // Mock driver for test DM endpoint
        $fakeDriver = $this->createFakeDriver(fn () => new DeliveryResult(ok: true, statusCode: 200));
        $this->app->bind('test.fake.telegram.driver', fn () => $fakeDriver);
        config(['bots.drivers.telegram' => 'test.fake.telegram.driver']);

        $this->actingAs($hr, 'sanctum')
            ->postJson("/api/bots/subscriptions/{$sub->id}/test")
            ->assertOk()
            ->assertJsonPath('data.last_delivery_status', 'sent');

        // Update filters & mute
        $this->actingAs($hr, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$sub->id}", [
                'categories' => ['leave', 'attendance'],
                'min_level' => 'warning',
                'mute_hours' => 4,
            ])
            ->assertOk()
            ->assertJsonPath('data.min_level', 'warning')
            ->assertJsonPath('data.is_muted', true);

        // Revoke via DELETE and verify PATCH cannot reactivate a revoked subscription
        $this->actingAs($superAdmin, 'sanctum')
            ->deleteJson("/api/bots/subscriptions/{$sub->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.revoked_reason', 'admin_revoked');

        $this->actingAs($superAdmin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$sub->id}", ['status' => 'active'])
            ->assertStatus(422);
    }

    public function test_org_less_non_super_admin_cannot_modify_global_or_org_integrations(): void
    {
        $org = Organization::firstOrFail();

        $orgLessAdmin = User::create([
            'name' => 'Org-less Admin',
            'email' => 'orgless-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => null,
            'is_active' => true,
        ]);
        $orgLessAdmin->assignRole('admin');

        $payload = [
            'is_active' => true,
            'credentials' => [
                'bot_token' => '111:orgless-attempt',
                'webhook_secret' => 'orgless-secret',
            ],
        ];

        // Without organization_id (defaults to null -> global) -> 403
        $this->actingAs($orgLessAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', $payload)
            ->assertStatus(403);

        // Explicit organization_id: null -> 403
        $this->actingAs($orgLessAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', array_merge($payload, ['organization_id' => null]))
            ->assertStatus(403);

        // Explicit organization_id pointing to an existing org -> 403
        $this->actingAs($orgLessAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', array_merge($payload, ['organization_id' => $org->id]))
            ->assertStatus(403);

        // (int) null coercion guard on GET integrations & POST register-webhook
        $this->actingAs($orgLessAdmin, 'sanctum')
            ->getJson('/api/bots/integrations?organization_id=0')
            ->assertStatus(403);

        $this->actingAs($orgLessAdmin, 'sanctum')
            ->postJson('/api/bots/integrations/telegram/register-webhook')
            ->assertStatus(403);

        $this->assertSame(0, BotIntegration::count());
    }

    public function test_cross_org_admin_cannot_view_or_mutate_other_organization_subscriptions(): void
    {
        $orgA = Organization::firstOrFail();
        $orgB = Organization::create([
            'name' => 'Tenant B',
            'code' => 'TENANT-B-UNIT',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $orgAAdmin = User::create([
            'name' => 'Org A Admin',
            'email' => 'unit-org-a-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);
        $orgAAdmin->assignRole('admin');

        $orgBAdmin = User::create([
            'name' => 'Org B Admin',
            'email' => 'unit-org-b-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);
        $orgBAdmin->assignRole('admin');

        $orgBSub = UserBotSubscription::create([
            'user_id' => $orgBAdmin->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-org-b-unit',
            'platform_chat_id' => 'tg-org-b-unit',
            'status' => UserBotSubscription::STATUS_ACTIVE,
            'verified_at' => now(),
        ]);

        $this->actingAs($orgAAdmin, 'sanctum')
            ->getJson('/api/bots/subscriptions')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($orgAAdmin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$orgBSub->id}", ['min_level' => 'critical'])
            ->assertStatus(403);

        $this->actingAs($orgAAdmin, 'sanctum')
            ->postJson("/api/bots/subscriptions/{$orgBSub->id}/test")
            ->assertStatus(403);

        $this->actingAs($orgAAdmin, 'sanctum')
            ->deleteJson("/api/bots/subscriptions/{$orgBSub->id}")
            ->assertStatus(403);

        $this->assertSame(UserBotSubscription::STATUS_ACTIVE, $orgBSub->fresh()->status);
    }

    public function test_alert_payload_formatted_text_rejects_non_http_hub_urls(): void
    {
        $jsPayload = new AlertPayload(
            title: 'XSS URL Test',
            message: 'Checking URL sanitization.',
            level: 'info',
            category: 'system',
            hubUrl: 'javascript:alert(1)'
        );

        $this->assertNull($jsPayload->safeHubUrl());
        $this->assertStringNotContainsString('javascript:', $jsPayload->formattedText());
        $this->assertStringNotContainsString('Open in Hub', $jsPayload->formattedText());
    }

    private function createFakeDriver(callable $sendDirectCallback): BotPlatformDriver
    {
        return new class($sendDirectCallback) implements BotPlatformDriver
        {
            public function __construct(private readonly mixed $callback)
            {
            }

            public function platform(): string
            {
                return 'telegram';
            }

            public function verifyRequest(Request $request, BotIntegration $integration): bool
            {
                return true;
            }

            public function parseInbound(Request $request): InboundMessage
            {
                return new InboundMessage('telegram', '1', '1', 'user', '/help', 'help');
            }

            public function reply(BotIntegration $integration, InboundMessage $inbound, string $message): void
            {
            }

            public function sendDirect(BotIntegration $integration, UserBotSubscription $subscription, AlertPayload $payload): DeliveryResult
            {
                return ($this->callback)($integration, $subscription, $payload);
            }

            public function registerWebhook(BotIntegration $integration): void
            {
                $integration->forceFill(['webhook_registered_at' => now(), 'last_webhook_error' => null])->save();
            }
        };
    }
}
