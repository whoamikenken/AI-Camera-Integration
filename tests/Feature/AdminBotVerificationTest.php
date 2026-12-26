<?php

namespace Tests\Feature;

use App\Jobs\SendAdminBotNotificationJob;
use App\Models\AuditLog;
use App\Models\BotIntegration;
use App\Models\BotVerificationToken;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotVerificationService;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Queue\Job as QueueJobContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpClientFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminBotVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $disableAutoAuth = true;

    private User $superAdmin;

    private User $admin;

    private User $hrManager;

    private User $security;

    private User $employee;

    private User $receptionist;

    private User $manager;

    private string $discordPublicKeyHex;

    private string $discordSecretKeyBin;

    private const TG_BOT_TOKEN = '11223344:tg-super-secret-bot-token';

    private const TG_WEBHOOK_SECRET = 'tg-super-secret-webhook-header';

    private const DC_APP_ID = '109283746501928374';

    private const DC_BOT_TOKEN = 'dc-super-secret-bot-token-xyz';

    private const VB_AUTH_TOKEN = 'vb-super-secret-auth-token-999';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->superAdmin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $this->hrManager = User::where('email', 'hr@camera.hub')->firstOrFail();
        $this->security = User::where('email', 'security@camera.hub')->firstOrFail();
        $this->employee = User::where('email', 'employee@camera.hub')->firstOrFail();
        $this->receptionist = User::where('email', 'reception@camera.hub')->firstOrFail();
        $this->manager = User::where('email', 'manager@camera.hub')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Organization Admin',
            'email' => 'org-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $this->superAdmin->organization_id,
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $keypair = sodium_crypto_sign_keypair();
        $this->discordPublicKeyHex = bin2hex(sodium_crypto_sign_publickey($keypair));
        $this->discordSecretKeyBin = sodium_crypto_sign_secretkey($keypair);

        config(['bots.public_base_url' => 'https://hub.example.test']);
    }

    public function test_bt01_eligible_and_ineligible_roles_issuing_pairing_codes(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);

        $eligibleUsers = [
            'super-admin' => $this->superAdmin,
            'admin' => $this->admin,
            'hr-manager' => $this->hrManager,
            'security' => $this->security,
        ];

        foreach ($eligibleUsers as $roleSlug => $user) {
            $response = $this->actingAs($user, 'sanctum')
                ->postJson('/api/bots/verification-code', ['platform' => 'telegram'])
                ->assertStatus(201);

            $plainCode = (string) $response->json('data.code');
            $this->assertMatchesRegularExpression(
                '/^HUB-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{4}-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{2}$/',
                $plainCode,
                "Expected HUB-XXXX-XX pairing code for {$roleSlug}"
            );
            $this->assertSame(600, $response->json('data.ttl_seconds'));
            $this->assertSame("https://t.me/HubTgBot?start={$plainCode}", $response->json('data.deep_link'));

            $hash = hash('sha256', $plainCode);
            $tokenRow = BotVerificationToken::where('token_hash', $hash)->first();
            $this->assertNotNull($tokenRow);
            $this->assertSame($user->id, $tokenRow->user_id);
            $this->assertSame('telegram', $tokenRow->platform);

            // Plaintext code must never appear in raw token storage or audit logs
            $rawRow = DB::table('bot_verification_tokens')->where('id', $tokenRow->id)->first();
            $this->assertNotSame($plainCode, $rawRow->token_hash);
            $this->assertSame($hash, $rawRow->token_hash);
        }

        $this->assertSame(4, AuditLog::where('action', 'bot.code_issued')->count());
        $auditDump = json_encode(AuditLog::where('action', 'bot.code_issued')->pluck('new_values')->all());
        $this->assertStringNotContainsString('HUB-', (string) $auditDump);

        $tokensBeforeIneligible = BotVerificationToken::count();

        foreach ([$this->employee, $this->receptionist, $this->manager] as $ineligibleUser) {
            $this->actingAs($ineligibleUser, 'sanctum')
                ->postJson('/api/bots/verification-code', ['platform' => 'telegram'])
                ->assertStatus(403);
        }

        $this->assertSame($tokensBeforeIneligible, BotVerificationToken::count());
    }

    public function test_bt02_valid_verify_on_all_platforms_consumes_token_audits_and_rejects_reuse(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        // 1. Telegram /verify CODE
        $tgCode = $this->issueCodeViaApi($this->superAdmin, 'telegram');
        $this->sendTelegramWebhook('tg-1001', 'super_tg', "/verify {$tgCode}")
            ->assertOk();

        $tgToken = BotVerificationToken::where('token_hash', hash('sha256', $tgCode))->firstOrFail();
        $this->assertNotNull($tgToken->consumed_at);
        $this->assertSame('tg-1001', $tgToken->consumed_by_platform_user_id);

        $this->assertDatabaseHas('user_bot_subscriptions', [
            'user_id' => $this->superAdmin->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-1001',
            'status' => 'active',
        ]);

        // Reusing the same Telegram code fails cleanly
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        $this->sendTelegramWebhook('tg-1002', 'other_tg', "/verify {$tgCode}")
            ->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->data()['text'] ?? '', 'invalid, expired, or mismatched code'));
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'platform' => 'telegram',
            'platform_user_id' => 'tg-1002',
        ]);

        // 2. Discord slash command /verify
        $dcCode = $this->issueCodeViaApi($this->admin, 'discord');
        $dcResponse = $this->sendDiscordSlashCommand('dc-2001', 'admin_dc', 'verify', [
            ['name' => 'code', 'type' => 3, 'value' => $dcCode],
        ])->assertOk()->assertJsonPath('type', 4)->assertJsonPath('data.flags', 64);

        $this->assertStringContainsString('Verified as', (string) $dcResponse->json('data.content'));
        $this->assertDatabaseHas('user_bot_subscriptions', [
            'user_id' => $this->admin->id,
            'platform' => 'discord',
            'platform_user_id' => 'dc-2001',
            'status' => 'active',
        ]);

        // Reusing Discord code fails
        $dcReuse = $this->sendDiscordSlashCommand('dc-2002', 'other_dc', 'verify', [
            ['name' => 'code', 'type' => 3, 'value' => $dcCode],
        ])->assertOk()->assertJsonPath('type', 4);
        $this->assertStringContainsString('invalid, expired, or mismatched code', (string) $dcReuse->json('data.content'));

        // 3. Viber text command "verify CODE"
        $vbCode = $this->issueCodeViaApi($this->hrManager, 'viber');
        $this->sendViberMessage('vb-3001', 'hr_vb', "verify {$vbCode}")
            ->assertOk();

        $this->assertDatabaseHas('user_bot_subscriptions', [
            'user_id' => $this->hrManager->id,
            'platform' => 'viber',
            'platform_user_id' => 'vb-3001',
            'status' => 'active',
        ]);

        // Reusing Viber code fails
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        $this->sendViberMessage('vb-3002', 'other_vb', "verify {$vbCode}")
            ->assertOk();

        Http::assertSent(fn ($req) => str_contains($req->data()['text'] ?? '', 'invalid, expired, or mismatched code'));
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'platform' => 'viber',
            'platform_user_id' => 'vb-3002',
        ]);

        // 4. Platform-bound rejection: Telegram code sent to Discord fails
        $tgOnlyCode = $this->issueCodeViaApi($this->security, 'telegram');
        $crossPlatform = $this->sendDiscordSlashCommand('dc-9001', 'sec_dc', 'verify', [
            ['name' => 'code', 'type' => 3, 'value' => $tgOnlyCode],
        ])->assertOk();
        $this->assertStringContainsString('invalid, expired, or mismatched code', (string) $crossPlatform->json('data.content'));

        $this->assertSame(3, AuditLog::where('action', 'bot.verified')->count());
        $this->assertSame(4, AuditLog::where('action', 'bot.verify_failed')->count());
    }

    public function test_bt03_expired_code_over_10_minutes_fails_and_audits_verify_failed(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $code = $this->issueCodeViaApi($this->superAdmin, 'telegram');

        $this->travel(11)->minutes();

        $this->sendTelegramWebhook('tg-exp-1', 'exp_user', "/verify {$code}")
            ->assertOk();

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendMessage')
                && str_contains($req->data()['text'] ?? '', 'expired');
        });

        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'platform' => 'telegram',
            'platform_user_id' => 'tg-exp-1',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.verify_failed',
        ]);
    }

    public function test_bt04_sixth_failed_verify_attempt_is_rate_limited_even_with_valid_code(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $attackerPlatformUserId = 'tg-brute-99';
        RateLimiter::clear("bot_verify:telegram:{$attackerPlatformUserId}");

        $validCode = $this->issueCodeViaApi($this->superAdmin, 'telegram');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->sendTelegramWebhook($attackerPlatformUserId, 'brute', '/verify HUB-BAD2-C' . $attempt)
                ->assertOk();
        }

        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();

        // 6th attempt supplies a REAL valid code, yet must still be rate-limited!
        $this->sendTelegramWebhook($attackerPlatformUserId, 'brute', "/verify {$validCode}")
            ->assertOk();

        Http::assertSent(function ($req) {
            return str_contains($req->url(), '/sendMessage')
                && str_contains($req->data()['text'] ?? '', 'Too many failed verification attempts');
        });

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bot.rate_limited',
        ]);
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'platform' => 'telegram',
            'platform_user_id' => $attackerPlatformUserId,
        ]);

        // Valid token remains unconsumed
        $token = BotVerificationToken::where('token_hash', hash('sha256', $validCode))->firstOrFail();
        $this->assertNull($token->consumed_at);
    }

    public function test_bt05_unverified_user_commands_and_arbitrary_text_rejected_without_exposing_hub_data(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);

        foreach (['/status', '/mute 8h', '/unmute', '/unlink', 'show me camera status'] as $commandText) {
            $this->resetHttpFake();
            $this->fakeSuccessPlatformApis();

            $this->sendTelegramWebhook('tg-stranger-1', 'stranger', $commandText)->assertOk();

            Http::assertSent(function ($req) {
                $text = (string) ($req->data()['text'] ?? '');

                return str_contains($text, 'Account not verified')
                    && ! str_contains($text, 'Pinnacle')
                    && ! str_contains($text, 'admin@camera.hub');
            });
        }

        // Discord unverified /status
        $dcReply = $this->sendDiscordSlashCommand('dc-stranger-1', 'stranger_dc', 'status')
            ->assertOk()
            ->assertJsonPath('type', 4)
            ->assertJsonPath('data.flags', 64);
        $this->assertStringContainsString('Account not verified', (string) $dcReply->json('data.content'));

        // Viber unverified arbitrary text
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        $this->sendViberMessage('vb-stranger-1', 'stranger_vb', 'status')->assertOk();
        Http::assertSent(fn ($req) => str_contains($req->data()['text'] ?? '', 'Account not verified'));
    }

    public function test_bt06_user_deactivation_immediately_revokes_subscriptions_and_blocks_outbound_dms(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $tgSub = $this->linkUserViaWebhook($this->admin, 'telegram', 'tg-deact-1', 'admin_tg');
        $dcSub = $this->linkUserViaWebhook($this->admin, 'discord', 'dc-deact-1', 'admin_dc');

        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();

        // Deactivate user via Eloquent -> UserObserver::updated revokes immediately
        $this->admin->forceFill(['is_active' => false])->save();

        $tgSub->refresh();
        $dcSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $tgSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $tgSub->revoked_reason);
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $dcSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $dcSub->revoked_reason);

        // Even if a job was already queued or re-dispatched, SendAdminBotNotificationJob sends zero DMs
        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Security Alert', 'Should not send to deactivated admin.', 'warning', 'security');
        Http::assertNothingSent();

        // Even an already-queued SendAdminBotNotificationJob executed directly after reactivation-bypass check sends 0 DMs
        $tgSub->forceFill(['status' => UserBotSubscription::STATUS_ACTIVE, 'revoked_reason' => null])->save();
        SendAdminBotNotificationJob::dispatchSync($tgSub->id, [
            'title' => 'Queued Before Deactivation',
            'message' => 'Must re-check is_active.',
            'level' => 'critical',
            'category' => 'security',
        ], 'telegram');

        Http::assertNothingSent();
        $tgSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $tgSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_INACTIVE, $tgSub->revoked_reason);
    }

    public function test_bt07_role_removal_via_remove_role_and_roles_sync_immediately_revokes_and_skips_dms(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $employeeRole = Role::where('slug', 'employee')->firstOrFail();

        // 1. removeRole() revokes active subscription immediately
        $hrSub = $this->linkUserViaWebhook($this->hrManager, 'telegram', 'tg-rem-hr', 'hr_tg');
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();

        $this->hrManager->removeRole('hr-manager');
        $this->hrManager->assignRole('employee');

        $hrSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $hrSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $hrSub->revoked_reason);

        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Leave Notice', 'Must skip demoted HR user.', 'warning', 'leave');
        Http::assertNothingSent();

        // 2. $user->roles()->sync([$employeeRole->id]) fires UserRole::deleted pivot hook & revokes
        $secSub = $this->linkUserViaWebhook($this->security, 'telegram', 'tg-rem-sec', 'sec_tg');
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();

        $this->security->roles()->sync([$employeeRole->id]);

        $secSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $secSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $secSub->revoked_reason);

        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Gate Tamper', 'Must skip demoted Security user.', 'critical', 'security');
        Http::assertNothingSent();
    }

    public function test_bt08_unlink_command_and_delete_endpoint_revoke_and_stop_deliveries(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        // 1. Self-unlink via /unlink webhook command
        $tgSub = $this->linkUserViaWebhook($this->admin, 'telegram', 'tg-unlink-1', 'admin_tg');
        $this->sendTelegramWebhook('tg-unlink-1', 'admin_tg', '/unlink')->assertOk();

        $tgSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $tgSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_UNLINKED, $tgSub->revoked_reason);

        // 2. Admin revocation via DELETE /api/bots/subscriptions/{id}
        $dcSub = $this->linkUserViaWebhook($this->hrManager, 'discord', 'dc-unlink-1', 'hr_dc');
        $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/bots/subscriptions/{$dcSub->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'revoked')
            ->assertJsonPath('data.revoked_reason', 'admin_revoked');

        $dcSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $dcSub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ADMIN_REVOKED, $dcSub->revoked_reason);

        // Revoked subscription cannot be reactivated via PATCH
        $this->actingAs($this->superAdmin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$dcSub->id}", ['status' => 'active'])
            ->assertStatus(422);

        // Subsequent alerts send zero DMs
        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Leave Approved', 'Should not deliver after unlink/delete.', 'info', 'leave');
        Http::assertNothingSent();
    }

    public function test_bt09_integrations_api_and_model_mask_secrets_and_db_stores_encrypted_ciphertext(): void
    {
        // Configure all 3 integrations via API
        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/telegram', [
                'is_active' => true,
                'bot_username' => 'HubTgBot',
                'credentials' => [
                    'bot_token' => self::TG_BOT_TOKEN,
                    'webhook_secret' => self::TG_WEBHOOK_SECRET,
                ],
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/discord', [
                'is_active' => true,
                'bot_username' => 'HubDcBot',
                'credentials' => [
                    'application_id' => self::DC_APP_ID,
                    'public_key' => $this->discordPublicKeyHex,
                    'bot_token' => self::DC_BOT_TOKEN,
                ],
            ])
            ->assertOk();

        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/viber', [
                'is_active' => true,
                'bot_username' => 'HubVbBot',
                'credentials' => [
                    'auth_token' => self::VB_AUTH_TOKEN,
                ],
            ])
            ->assertOk();

        // 1. GET /api/bots/integrations masks all credentials
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/bots/integrations')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $rawResponseBody = $response->getContent();
        foreach ([self::TG_BOT_TOKEN, self::TG_WEBHOOK_SECRET, $this->discordPublicKeyHex, self::DC_BOT_TOKEN, self::VB_AUTH_TOKEN] as $secret) {
            $this->assertStringNotContainsString($secret, $rawResponseBody);
        }

        // 2. Serialized Eloquent models ($hidden = ['credentials']) hide credentials completely
        $modelsJson = BotIntegration::all()->toJson();
        foreach ([self::TG_BOT_TOKEN, self::TG_WEBHOOK_SECRET, $this->discordPublicKeyHex, self::DC_BOT_TOKEN, self::VB_AUTH_TOKEN] as $secret) {
            $this->assertStringNotContainsString($secret, $modelsJson);
        }

        // 3. Raw DB column `bot_integrations.credentials` is encrypted ciphertext, NOT plaintext JSON
        $rawRows = DB::table('bot_integrations')->get();
        $this->assertCount(3, $rawRows);

        foreach ($rawRows as $row) {
            $this->assertIsString($row->credentials);
            $this->assertFalse(str_starts_with($row->credentials, '{'));
            $this->assertNull(json_decode($row->credentials, true));
            $this->assertStringNotContainsString(self::TG_BOT_TOKEN, $row->credentials);
            $this->assertStringNotContainsString(self::DC_BOT_TOKEN, $row->credentials);
            $this->assertStringNotContainsString(self::VB_AUTH_TOKEN, $row->credentials);
        }
    }

    public function test_bt10_invalid_webhook_signatures_discord_ping_and_viber_disabled_by_default(): void
    {
        Http::fake();

        // Seed Telegram + Discord active; Viber configured with credentials but disabled by default (is_active = false)
        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => self::TG_BOT_TOKEN, 'webhook_secret' => self::TG_WEBHOOK_SECRET],
        ]);
        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'discord',
            'is_active' => true,
            'credentials' => [
                'application_id' => self::DC_APP_ID,
                'public_key' => $this->discordPublicKeyHex,
                'bot_token' => self::DC_BOT_TOKEN,
            ],
        ]);
        $viber = BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'viber',
            'credentials' => ['auth_token' => self::VB_AUTH_TOKEN],
        ]);
        $this->assertFalse($viber->is_active);

        // 1. Telegram invalid secret token -> 401
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'invalid-secret'])
            ->postJson('/api/webhooks/bots/telegram', [
                'update_id' => 1,
                'message' => [
                    'from' => ['id' => 100, 'is_bot' => false],
                    'chat' => ['id' => 100],
                    'text' => '/help',
                ],
            ])
            ->assertStatus(401);

        // 2. Discord invalid Ed25519 signature -> 401
        $pingBody = json_encode(['id' => '1', 'type' => 1, 'token' => 'ping-tok']);
        $nowTs = (string) time();
        $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => str_repeat('cd', 64),
            'HTTP_X_SIGNATURE_TIMESTAMP' => $nowTs,
        ], $pingBody)->assertStatus(401);

        // 3. Discord >5 min stale timestamp (even with valid Ed25519 signature) -> 401
        $staleTs = (string) (time() - 305);
        $staleSig = bin2hex(sodium_crypto_sign_detached($staleTs . $pingBody, $this->discordSecretKeyBin));
        $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => $staleSig,
            'HTTP_X_SIGNATURE_TIMESTAMP' => $staleTs,
        ], $pingBody)->assertStatus(401);

        // 4. Valid Discord PING -> 200 {"type":1}
        $validSig = bin2hex(sodium_crypto_sign_detached($nowTs . $pingBody, $this->discordSecretKeyBin));
        $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => $validSig,
            'HTTP_X_SIGNATURE_TIMESTAMP' => $nowTs,
        ], $pingBody)->assertOk()->assertExactJson(['type' => 1]);

        // 5. Viber disabled by default rejects even validly signed webhook -> 401 AND skips deliveries
        $vbBody = json_encode(['event' => 'webhook', 'timestamp' => time()]);
        $vbValidSig = hash_hmac('sha256', $vbBody, self::VB_AUTH_TOKEN);
        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $vbValidSig,
        ], $vbBody)->assertStatus(401);

        UserBotSubscription::create([
            'user_id' => $this->superAdmin->id,
            'platform' => 'viber',
            'platform_user_id' => 'vb-disabled-1',
            'platform_chat_id' => 'vb-disabled-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);
        NotificationService::notifyAdmins('Test Alert', 'Should skip disabled Viber.', 'info', 'system');
        Http::assertNothingSent();

        // 6. Enable Viber via API -> invalid signature returns 401; valid signature returns 200
        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson('/api/bots/integrations/viber', ['is_active' => true])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => 'bad-hmac-signature',
        ], $vbBody)->assertStatus(401);

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $vbValidSig,
        ], $vbBody)->assertOk()->assertExactJson(['status' => 0, 'status_message' => 'ok']);

        Http::assertNothingSent();
    }

    public function test_bt11_blocked_bot_errors_revoke_subscriptions_with_zero_retries(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);

        $tgSub = UserBotSubscription::create([
            'user_id' => $this->superAdmin->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-block-1',
            'platform_chat_id' => 'tg-block-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);
        $dcSub = UserBotSubscription::create([
            'user_id' => $this->admin->id,
            'platform' => 'discord',
            'platform_user_id' => 'dc-block-1',
            'platform_chat_id' => 'dc-dm-block-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);
        $vbSub = UserBotSubscription::create([
            'user_id' => $this->hrManager->id,
            'platform' => 'viber',
            'platform_user_id' => 'vb-block-1',
            'platform_chat_id' => 'vb-block-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response([
                'ok' => false,
                'error_code' => 403,
                'description' => 'Forbidden: bot was blocked by the user',
            ], 403),
            'https://discord.com/api/v10/*' => Http::response([
                'code' => 50007,
                'message' => 'Cannot send messages to this user',
            ], 403),
            'https://chatapi.viber.com/pa/send_message' => Http::response([
                'status' => 5,
                'status_message' => 'receiverNotSubscribed',
            ], 200),
        ]);

        // Test async queue contract: job must NOT call release() or throw on blocked_bot!
        foreach ([$tgSub, $dcSub, $vbSub] as $sub) {
            $mockQueueJob = $this->createMock(QueueJobContract::class);
            $mockQueueJob->method('getConnectionName')->willReturn('redis');
            $mockQueueJob->expects($this->never())->method('release');

            $job = new SendAdminBotNotificationJob($sub->id, [
                'title' => 'Leave Policy Update',
                'message' => 'Testing blocked bot revocation.',
                'level' => 'info',
                'category' => 'leave',
            ], $sub->platform);
            $job->setJob($mockQueueJob);
            $job->handle(app(BotVerificationService::class), app(BotDriverManager::class));
        }

        // Exactly 1 HTTP call per blocked subscription (zero retries)
        Http::assertSentCount(3);

        foreach ([$tgSub, $dcSub, $vbSub] as $sub) {
            $sub->refresh();
            $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub->status);
            $this->assertSame(UserBotSubscription::REVOKED_BLOCKED_BOT, $sub->revoked_reason);
            $this->assertSame('failed', $sub->last_delivery_status);
        }

        $this->assertSame(3, AuditLog::where('action', 'bot.revoked')->count());

        // Subsequent notification sends 0 HTTP requests
        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Follow-up', 'Should not retry blocked subs.', 'critical', 'leave');
        Http::assertNothingSent();
    }

    public function test_bt12_outbound_dms_contain_text_and_hub_link_only_and_honor_min_level_filter(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        // Multi-platform linking for super-admin + min_level=critical filter on org-admin
        $this->linkUserViaWebhook($this->superAdmin, 'telegram', 'tg-safe-1', 'super_tg');
        $this->linkUserViaWebhook($this->superAdmin, 'discord', 'dc-safe-1', 'super_dc');
        $this->linkUserViaWebhook($this->superAdmin, 'viber', 'vb-safe-1', 'super_vb');
        $adminTgSub = $this->linkUserViaWebhook($this->admin, 'telegram', 'tg-crit-only', 'admin_tg');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$adminTgSub->id}", ['min_level' => 'critical'])
            ->assertOk();

        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();

        NotificationService::notifyAdmins(
            'Stranger Detected at Gate 1',
            'Unregistered individual captured on Gate 1 camera.',
            'warning',
            'security',
            '#alerts',
            [
                'device_id' => 'CAM-01',
                'snap_pic_url' => 'https://hub.example.test/api/media/snaps/secret-snap.jpg',
                'scene_pic_url' => 'https://hub.example.test/api/media/scenes/secret-scene.jpg',
                'photo_base64' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQ',
                'face_template' => 'biometric-embedding-vector-xyz',
                'biometric_template' => 'bio-template-999',
                'id_card' => 'ID-99887766',
                'tel_num' => '+639171234567',
                'address' => '742 Evergreen Terrace',
            ]
        );

        // super-admin (3 platforms) receives warning; org-admin (min_level=critical) is skipped
        // Discord makes 2 HTTP calls (@me/channels + messages), Telegram makes 1, Viber makes 1 = 4 HTTP calls total
        Http::assertSentCount(4);

        $outboundRequests = Http::recorded();
        $allOutboundBodies = '';
        foreach ($outboundRequests as [$request, $response]) {
            $allOutboundBodies .= "\n" . json_encode($request->data(), JSON_UNESCAPED_SLASHES);
        }

        // Verify text + Hub link are present
        $this->assertStringContainsString('Stranger Detected at Gate 1', $allOutboundBodies);
        $this->assertStringContainsString('https://hub.example.test/#alerts', $allOutboundBodies);
        $this->assertStringContainsString('CAM-01', $allOutboundBodies);

        // Verify zero snapshot image URLs, Base64 photos, biometric templates, or personal IDs
        foreach ([
            'secret-snap.jpg',
            'secret-scene.jpg',
            'data:image/jpeg',
            '/9j/4AAQSkZJRg',
            'biometric-embedding-vector-xyz',
            'bio-template-999',
            'ID-99887766',
            '+639171234567',
            '742 Evergreen Terrace',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $allOutboundBodies);
        }

        // Verify Telegram payload has no photo/image attachment fields
        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'api.telegram.org')) {
                return false;
            }
            $data = $req->data();

            return ! isset($data['photo'])
                && ($data['disable_web_page_preview'] ?? false) === true
                && ($data['reply_markup']['inline_keyboard'][0][0]['url'] ?? null) === 'https://hub.example.test/#alerts';
        });

        // Verify Discord payload has no embed.image / embed.thumbnail and includes Open in Hub button
        Http::assertSent(function ($req) {
            if (! str_ends_with($req->url(), '/messages')) {
                return false;
            }
            $data = $req->data();

            return ! isset($data['embeds'][0]['image'])
                && ! isset($data['embeds'][0]['thumbnail'])
                && ($data['components'][0]['components'][0]['url'] ?? null) === 'https://hub.example.test/#alerts';
        });

        // Verify Viber payload is text + open-url keyboard (never picture/rich_media)
        Http::assertSent(function ($req) {
            if (! str_contains($req->url(), 'chatapi.viber.com')) {
                return false;
            }
            $data = $req->data();

            return ($data['type'] ?? null) === 'text'
                && ! isset($data['media'])
                && ($data['keyboard']['Buttons'][0]['ActionType'] ?? null) === 'open-url'
                && ($data['keyboard']['Buttons'][0]['ActionBody'] ?? null) === 'https://hub.example.test/#alerts';
        });

        // org-admin (min_level=critical) was NOT notified
        $adminTgSub->refresh();
        $this->assertNull($adminTgSub->last_notified_at);
    }

    public function test_role_category_scoping_hr_manager_vs_security(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $hrSub = $this->linkUserViaWebhook($this->hrManager, 'telegram', 'tg-scope-hr', 'hr_tg');
        $secSub = $this->linkUserViaWebhook($this->security, 'telegram', 'tg-scope-sec', 'sec_tg');

        // 1. Leave alert -> delivered ONLY to hr-manager
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Leave Filed', 'Employee requested 2 days leave.', 'info', 'leave');

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $hrSub->platform_chat_id);
        Http::assertNotSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $secSub->platform_chat_id);

        // 2. Attendance alert -> delivered ONLY to hr-manager
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Late Arrival Spike', 'Multiple late check-ins.', 'warning', 'attendance');

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $hrSub->platform_chat_id);

        // 3. Security alert -> delivered ONLY to security
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Perimeter Breach', 'Unauthorized entry detected.', 'warning', 'security');

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $secSub->platform_chat_id);
        Http::assertNotSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $hrSub->platform_chat_id);

        // 4. Device alert -> delivered ONLY to security
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Camera Disconnected', 'Gate 3 camera offline.', 'error', 'device');

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => (string) ($req->data()['chat_id'] ?? '') === $secSub->platform_chat_id);

        // 5. System alert -> neither hr-manager nor security receives it
        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Database Backup', 'System maintenance complete.', 'info', 'system');
        Http::assertNothingSent();
    }

    public function test_mute_suppresses_info_warning_error_but_critical_bypasses_mute(): void
    {
        $this->seedAllActiveIntegrations($this->superAdmin->organization_id);
        $this->fakeSuccessPlatformApis();

        $sub = $this->linkUserViaWebhook($this->superAdmin, 'telegram', 'tg-mute-flow', 'super_tg');

        // User mutes via bot command /mute 8h
        $this->sendTelegramWebhook('tg-mute-flow', 'super_tg', '/mute 8h')->assertOk();
        $sub->refresh();
        $this->assertTrue($sub->isMuted());

        // Info, warning, and error alerts are suppressed while muted
        $this->resetHttpFake();
        Http::fake();
        NotificationService::notifyAdmins('Info Alert', 'Suppressed info.', 'info', 'security');
        NotificationService::notifyAdmins('Warning Alert', 'Suppressed warning.', 'warning', 'security');
        NotificationService::notifyAdmins('Error Alert', 'Suppressed error.', 'error', 'security');
        Http::assertNothingSent();

        // Critical alert bypasses /mute and delivers
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Critical Emergency', 'Immediate attention required.', 'critical', 'security');

        Http::assertSentCount(1);
        Http::assertSent(function ($req) use ($sub) {
            return (string) ($req->data()['chat_id'] ?? '') === $sub->platform_chat_id
                && str_contains((string) ($req->data()['text'] ?? ''), 'Critical Emergency');
        });

        // /unmute restores normal alerts
        $this->sendTelegramWebhook('tg-mute-flow', 'super_tg', '/unmute')->assertOk();
        $sub->refresh();
        $this->assertFalse($sub->isMuted());

        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Post-Unmute Warning', 'Delivered again.', 'warning', 'security');
        Http::assertSentCount(1);
    }

    public function test_org_bot_overrides_global_falls_back_to_global_and_rejects_cross_org_verify(): void
    {
        $this->fakeSuccessPlatformApis();

        $orgA = Organization::firstOrFail();
        $orgB = Organization::create([
            'name' => 'Branch Org B',
            'code' => 'ORG-B',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $adminOrgB = User::create([
            'name' => 'Org B Admin',
            'email' => 'admin-b@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);
        $adminOrgB->assignRole('admin');

        // Configure global (NULL org) Telegram bot AND Org A Telegram bot
        $globalSecret = 'global-tg-webhook-secret';
        $orgASecret = 'org-a-tg-webhook-secret';

        BotIntegration::create([
            'organization_id' => null,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'GlobalHubBot',
            'credentials' => ['bot_token' => '000111:global-token', 'webhook_secret' => $globalSecret],
        ]);
        BotIntegration::create([
            'organization_id' => $orgA->id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'OrgAHubBot',
            'credentials' => ['bot_token' => '000222:org-a-token', 'webhook_secret' => $orgASecret],
        ]);

        // Org A admin gets Org A deep link; Org B admin falls back to global bot
        $codeA = $this->issueCodeViaApi($this->admin, 'telegram', 'OrgAHubBot');
        $codeB = $this->issueCodeViaApi($adminOrgB, 'telegram', 'GlobalHubBot');

        // Cross-org / shadowed-global mismatch: Org A code submitted to Global bot webhook is rejected!
        $this->sendTelegramWebhook('tg-org-a', 'org_a_admin', "/verify {$codeA}", $globalSecret)
            ->assertOk();
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'user_id' => $this->admin->id,
            'platform' => 'telegram',
        ]);
        $tokenA = BotVerificationToken::where('token_hash', hash('sha256', $codeA))->firstOrFail();
        $this->assertNull($tokenA->consumed_at);

        // Org B code submitted to Org A webhook is also rejected!
        $this->sendTelegramWebhook('tg-org-b', 'org_b_admin', "/verify {$codeB}", $orgASecret)
            ->assertOk();
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'user_id' => $adminOrgB->id,
            'platform' => 'telegram',
        ]);

        // Submitting each code to its resolved integration succeeds
        $this->sendTelegramWebhook('tg-org-a', 'org_a_admin', "/verify {$codeA}", $orgASecret)->assertOk();
        $this->sendTelegramWebhook('tg-org-b', 'org_b_admin', "/verify {$codeB}", $globalSecret)->assertOk();

        $this->assertDatabaseHas('user_bot_subscriptions', ['user_id' => $this->admin->id, 'status' => 'active']);
        $this->assertDatabaseHas('user_bot_subscriptions', ['user_id' => $adminOrgB->id, 'status' => 'active']);

        // Delivery uses Org A token for Org A admin and Global token for Org B admin (fallback)
        $this->resetHttpFake();
        $this->fakeSuccessPlatformApis();
        NotificationService::notifyAdmins('Multi-Org Test', 'Testing org override & fallback.', 'info', 'security');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'bot000222:org-a-token/sendMessage')
            && (string) ($req->data()['chat_id'] ?? '') === 'tg-org-a');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'bot000111:global-token/sendMessage')
            && (string) ($req->data()['chat_id'] ?? '') === 'tg-org-b');
    }

    private function seedAllActiveIntegrations(?int $orgId): void
    {
        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'HubTgBot',
            'credentials' => [
                'bot_token' => self::TG_BOT_TOKEN,
                'webhook_secret' => self::TG_WEBHOOK_SECRET,
            ],
        ]);

        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'discord',
            'is_active' => true,
            'bot_username' => 'HubDiscordBot',
            'credentials' => [
                'application_id' => self::DC_APP_ID,
                'public_key' => $this->discordPublicKeyHex,
                'bot_token' => self::DC_BOT_TOKEN,
            ],
        ]);

        BotIntegration::create([
            'organization_id' => $orgId,
            'platform' => 'viber',
            'is_active' => true,
            'bot_username' => 'HubViberBot',
            'credentials' => [
                'auth_token' => self::VB_AUTH_TOKEN,
            ],
        ]);
    }

    private function fakeSuccessPlatformApis(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'dc-dm-channel-1'], 200),
            'https://discord.com/api/v10/channels/*/messages' => Http::response(['id' => 'dc-msg-1'], 200),
            'https://chatapi.viber.com/*' => Http::response(['status' => 0, 'status_message' => 'ok'], 200),
        ]);
    }

    private function resetHttpFake(): void
    {
        Http::swap(new HttpClientFactory());
    }

    private function issueCodeViaApi(User $user, string $platform, ?string $expectedTgBot = null): string
    {
        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/bots/verification-code', ['platform' => $platform])
            ->assertStatus(201);

        $code = (string) $response->json('data.code');
        if ($expectedTgBot !== null) {
            $this->assertSame("https://t.me/{$expectedTgBot}?start={$code}", $response->json('data.deep_link'));
        }

        return $code;
    }

    private function linkUserViaWebhook(User $user, string $platform, string $platformUserId, string $username): UserBotSubscription
    {
        $code = $this->issueCodeViaApi($user, $platform);

        match ($platform) {
            'telegram' => $this->sendTelegramWebhook($platformUserId, $username, "/verify {$code}")->assertOk(),
            'discord' => $this->sendDiscordSlashCommand($platformUserId, $username, 'verify', [
                ['name' => 'code', 'type' => 3, 'value' => $code],
            ])->assertOk(),
            'viber' => $this->sendViberMessage($platformUserId, $username, "verify {$code}")->assertOk(),
        };

        return UserBotSubscription::where('platform', $platform)
            ->where('platform_user_id', $platformUserId)
            ->firstOrFail();
    }

    private function sendTelegramWebhook(
        string $platformUserId,
        string $username,
        string $text,
        string $secret = self::TG_WEBHOOK_SECRET
    ): TestResponse {
        return $this->withHeaders([
            'X-Telegram-Bot-Api-Secret-Token' => $secret,
        ])->postJson('/api/webhooks/bots/telegram', [
            'update_id' => random_int(10000, 99999),
            'message' => [
                'message_id' => random_int(1, 9999),
                'from' => [
                    'id' => $platformUserId,
                    'is_bot' => false,
                    'username' => $username,
                ],
                'chat' => [
                    'id' => $platformUserId,
                    'type' => 'private',
                ],
                'text' => $text,
            ],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     */
    private function sendDiscordSlashCommand(
        string $platformUserId,
        string $username,
        string $command,
        array $options = []
    ): TestResponse {
        $payload = [
            'id' => 'int-' . random_int(1000, 9999),
            'type' => 2,
            'token' => 'interaction-tok',
            'user' => [
                'id' => $platformUserId,
                'username' => $username,
            ],
            'data' => [
                'name' => $command,
                'options' => $options,
            ],
        ];

        $rawBody = (string) json_encode($payload);
        $ts = (string) time();
        $sig = bin2hex(sodium_crypto_sign_detached($ts . $rawBody, $this->discordSecretKeyBin));

        return $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => $sig,
            'HTTP_X_SIGNATURE_TIMESTAMP' => $ts,
        ], $rawBody);
    }

    private function sendViberMessage(string $platformUserId, string $username, string $text): TestResponse
    {
        $payload = [
            'event' => 'message',
            'timestamp' => time(),
            'sender' => [
                'id' => $platformUserId,
                'name' => $username,
            ],
            'message' => [
                'type' => 'text',
                'text' => $text,
            ],
        ];

        $rawBody = (string) json_encode($payload);
        $sig = hash_hmac('sha256', $rawBody, self::VB_AUTH_TOKEN);

        return $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $sig,
        ], $rawBody);
    }
}
