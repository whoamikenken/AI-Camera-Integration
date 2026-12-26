<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BotIntegration;
use App\Models\BotVerificationToken;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotVerificationService;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminBotChallengerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $disableAutoAuth = true;

    private User $superAdmin;

    private User $admin;

    private string $discordPublicKeyHex;

    private string $discordSecretKeyBin;

    private const TG_BOT_TOKEN = '11223344:challenger-tg-token';

    private const TG_WEBHOOK_SECRET = 'challenger-tg-secret';

    private const VB_AUTH_TOKEN = 'challenger-vb-auth-token';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->superAdmin = User::where('email', 'admin@camera.hub')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Org A Admin',
            'email' => 'org-a-admin@camera.hub',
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

    public function test_discord_malformed_hex_and_exact_timestamp_skew_boundaries(): void
    {
        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'discord',
            'is_active' => true,
            'credentials' => [
                'application_id' => '100200300400',
                'public_key' => $this->discordPublicKeyHex,
                'bot_token' => 'dc-token-1',
            ],
        ]);

        $pingBody = json_encode(['id' => '1', 'type' => 1, 'token' => 'tok-1']);
        $now = time();

        // Malformed hex in signature (odd length, non-hex, short length) -> clean 401 without PHP warning
        foreach (['abc', 'zzzz', str_repeat('ab', 32), ''] as $badSig) {
            $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $badSig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => (string) $now,
            ], $pingBody)->assertStatus(401);
        }

        // Exact 300s past and future boundaries -> 200 {"type":1}
        foreach ([$now - 300, $now + 300] as $boundaryTs) {
            $ts = (string) $boundaryTs;
            $sig = bin2hex(sodium_crypto_sign_detached($ts . $pingBody, $this->discordSecretKeyBin));
            $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $sig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $ts,
            ], $pingBody)->assertOk()->assertExactJson(['type' => 1]);
        }

        // 301s past and future -> 401
        foreach ([$now - 301, $now + 301] as $skewedTs) {
            $ts = (string) $skewedTs;
            $sig = bin2hex(sodium_crypto_sign_detached($ts . $pingBody, $this->discordSecretKeyBin));
            $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $sig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $ts,
            ], $pingBody)->assertStatus(401);
        }

        // Malformed hex in stored integration public_key -> clean 401 without SodiumException/warning
        BotIntegration::where('platform', 'discord')->update(['is_active' => false]);
        BotIntegration::create([
            'organization_id' => null,
            'platform' => 'discord',
            'is_active' => true,
            'credentials' => [
                'application_id' => '100200300401',
                'public_key' => 'abc', // odd-length hex
                'bot_token' => 'dc-token-2',
            ],
        ]);
        $sig = bin2hex(sodium_crypto_sign_detached($now . $pingBody, $this->discordSecretKeyBin));
        $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => $sig,
            'HTTP_X_SIGNATURE_TIMESTAMP' => (string) $now,
        ], $pingBody)->assertStatus(401);
    }

    public function test_telegram_empty_or_whitespace_secret_token_and_viber_case_insensitive_hmac(): void
    {
        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => self::TG_BOT_TOKEN,
                'webhook_secret' => self::TG_WEBHOOK_SECRET,
            ],
        ]);

        $tgPayload = [
            'update_id' => 1,
            'message' => [
                'from' => ['id' => 111, 'is_bot' => false, 'username' => 'u'],
                'chat' => ['id' => 111],
                'text' => '/help',
            ],
        ];

        foreach (['', '   ', "\t\n"] as $blankHeader) {
            $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $blankHeader])
                ->postJson('/api/webhooks/bots/telegram', $tgPayload)
                ->assertStatus(401);
        }

        // Whitespace-only stored webhook_secret must never match whitespace header
        $tgIntegration = BotIntegration::where('platform', 'telegram')->firstOrFail();
        $tgIntegration->forceFill([
            'credentials' => ['bot_token' => self::TG_BOT_TOKEN, 'webhook_secret' => '   '],
        ])->save();

        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => '   '])
            ->postJson('/api/webhooks/bots/telegram', $tgPayload)
            ->assertStatus(401);

        // Viber: disabled returns 401; enabled accepts both lowercase and uppercase HMAC hex
        $viber = BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'viber',
            'is_active' => false,
            'credentials' => ['auth_token' => self::VB_AUTH_TOKEN],
        ]);

        $vbBody = json_encode(['event' => 'webhook', 'timestamp' => time()]);
        $vbHmacLower = strtolower(hash_hmac('sha256', $vbBody, self::VB_AUTH_TOKEN));
        $vbHmacUpper = strtoupper($vbHmacLower);

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $vbHmacUpper,
        ], $vbBody)->assertStatus(401);

        $viber->forceFill(['is_active' => true])->save();

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $vbHmacLower,
        ], $vbBody)->assertOk()->assertExactJson(['status' => 0, 'status_message' => 'ok']);

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $vbHmacUpper,
        ], $vbBody)->assertOk()->assertExactJson(['status' => 0, 'status_message' => 'ok']);
    }

    public function test_verify_normalization_single_use_invalidation_and_identity_transfer(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'ChallengerBot',
            'credentials' => [
                'bot_token' => self::TG_BOT_TOKEN,
                'webhook_secret' => self::TG_WEBHOOK_SECRET,
            ],
        ]);

        $service = app(BotVerificationService::class);
        RateLimiter::clear('bot_verify:telegram:tg-norm-1');

        // Issuing a second code invalidates the first code
        $first = $service->issueCode($this->superAdmin, 'telegram');
        $second = $service->issueCode($this->superAdmin, 'telegram');

        $this->sendTelegramWebhook('tg-norm-1', 'norm_user', '  /VERIFY   ' . strtolower($first['code']) . '  ')
            ->assertOk();
        $this->assertDatabaseMissing('user_bot_subscriptions', [
            'platform' => 'telegram',
            'platform_user_id' => 'tg-norm-1',
        ]);

        // Lowercase + extra spaces with second valid code succeeds
        $this->sendTelegramWebhook('tg-norm-1', 'norm_user', '  /verify   ' . strtolower($second['code']) . '   ')
            ->assertOk();

        $sub = UserBotSubscription::where('platform', 'telegram')
            ->where('platform_user_id', 'tg-norm-1')
            ->firstOrFail();
        $this->assertSame($this->superAdmin->id, $sub->user_id);
        $this->assertSame('active', $sub->status);

        // Reusing consumed token fails
        $reuse = $service->verifyCode('telegram', 'tg-norm-2', $second['code']);
        $this->assertFalse($reuse['ok']);
        $this->assertSame('already_used', $reuse['reason']);

        // Transferring (telegram, tg-norm-1) to another eligible user updates ownership & audits moved_from_user_id
        $transferCode = $service->issueCode($this->admin, 'telegram');
        $this->sendTelegramWebhook('tg-norm-1', 'norm_user', '/verify ' . strtolower($transferCode['code']))
            ->assertOk();

        $sub->refresh();
        $this->assertSame($this->admin->id, $sub->user_id);
        $this->assertSame(1, UserBotSubscription::where('platform', 'telegram')->where('platform_user_id', 'tg-norm-1')->count());

        $transferAudit = AuditLog::where('action', 'bot.verified')->latest('id')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $transferAudit->new_values['moved_from_user_id'] ?? null);
    }

    public function test_pii_nested_mixed_case_meta_and_html_injection_in_reply_and_dm(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => self::TG_BOT_TOKEN,
                'webhook_secret' => self::TG_WEBHOOK_SECRET,
            ],
        ]);

        $xssAdmin = User::create([
            'name' => 'Alice <script>alert(1)</script> & Bob',
            'email' => 'alice-xss@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $this->superAdmin->organization_id,
            'is_active' => true,
        ]);
        $xssAdmin->assignRole('admin');

        $issued = app(BotVerificationService::class)->issueCode($xssAdmin, 'telegram');
        $this->sendTelegramWebhook('tg-xss-1', 'alice_tg', '/verify ' . $issued['code'])->assertOk();
        $this->sendTelegramWebhook('tg-xss-1', 'alice_tg', '/status')->assertOk();

        // /status reply must HTML-escape user name in parse_mode=HTML
        Http::assertSent(function ($req) {
            $text = (string) ($req->data()['text'] ?? '');

            return ($req->data()['parse_mode'] ?? '') === 'HTML'
                && str_contains($text, 'Alice &lt;script&gt;alert(1)&lt;/script&gt; &amp; Bob')
                && ! str_contains($text, '<script>');
        });

        // Mixed-case & nested PII/biometric/image keys are stripped before DM delivery
        $payload = new AlertPayload(
            title: 'Alert <b>Test</b> & Check',
            message: 'Body <script>evil()</script> & more',
            level: 'warning',
            category: 'security',
            hubUrl: 'javascript:alert(1)',
            meta: [
                'device_id' => 'CAM-09',
                'SanpPic' => 'https://hub.example.test/sanp.jpg',
                'Photo_Base64' => 'data:image/jpeg;base64,AAAA',
                'ID_CARD' => 'ID-123456',
                'Biometric_Template' => 'vec-999',
                'nested_array' => ['ID_CARD' => 'nested-id', 'SanpPic' => 'nested-pic'],
                'nested_object' => (object) ['secret' => 'obj-secret'],
            ]
        );

        $this->assertSame(['device_id' => 'CAM-09'], $payload->meta);

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2]], 200),
        ]);

        $sub = UserBotSubscription::where('platform', 'telegram')->where('platform_user_id', 'tg-xss-1')->firstOrFail();
        $res = app(BotDriverManager::class)->driver('telegram')->sendDirect(
            BotIntegration::where('platform', 'telegram')->firstOrFail(),
            $sub,
            $payload
        );
        $this->assertTrue($res->ok);

        Http::assertSent(function ($req) {
            $data = $req->data();
            $text = (string) ($data['text'] ?? '');

            return ! isset($data['reply_markup'])
                && ! str_contains($text, '<script>')
                && ! str_contains($text, 'javascript:alert(1)')
                && str_contains($text, '&lt;script&gt;evil()&lt;/script&gt; &amp; more')
                && ! str_contains($text, 'ID-123456')
                && ! str_contains($text, 'vec-999')
                && ! str_contains($text, 'sanp.jpg');
        });
    }

    public function test_regression_bot_command_router_enforces_cross_org_isolation_for_verified_commands(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $orgA = Organization::firstOrFail();
        $orgB = Organization::create([
            'name' => 'Tenant Org B',
            'code' => 'ORG-B-CHAL',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        BotIntegration::create([
            'organization_id' => $orgA->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '111:ORG-A', 'webhook_secret' => 'sec-org-a'],
        ]);
        BotIntegration::create([
            'organization_id' => $orgB->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '222:ORG-B', 'webhook_secret' => 'sec-org-b'],
        ]);

        $issued = app(BotVerificationService::class)->issueCode($this->admin, 'telegram');
        $this->sendTelegramWebhook('tg-org-a-user', 'org_a_admin', '/verify ' . $issued['code'], 'sec-org-a')
            ->assertOk();

        // Org B bot receives /status and /unlink from the same platform_user_id:
        // Must NOT leak Org A admin's details or unlink Org A admin's subscription!
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2]], 200),
        ]);

        $this->sendTelegramWebhook('tg-org-a-user', 'org_a_admin', '/status', 'sec-org-b')->assertOk();
        $this->sendTelegramWebhook('tg-org-a-user', 'org_a_admin', '/unlink', 'sec-org-b')->assertOk();

        Http::assertNotSent(fn ($req) => str_contains((string) ($req->data()['text'] ?? ''), $this->admin->email));

        $sub = UserBotSubscription::where('platform', 'telegram')
            ->where('platform_user_id', 'tg-org-a-user')
            ->firstOrFail();
        $this->assertSame(UserBotSubscription::STATUS_ACTIVE, $sub->status);
    }

    public function test_regression_org_admin_cannot_manage_other_organization_bot_subscriptions(): void
    {
        $orgB = Organization::create([
            'name' => 'Other Org B',
            'code' => 'ORG-B-IDOR',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $orgBAdmin = User::create([
            'name' => 'Org B Admin',
            'email' => 'org-b-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);
        $orgBAdmin->assignRole('admin');

        $orgBSub = UserBotSubscription::create([
            'user_id' => $orgBAdmin->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-org-b-sub',
            'platform_chat_id' => 'tg-org-b-sub',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        // Org A admin (non-super-admin) must get 403 when mutating/revoking/testing Org B's subscription
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$orgBSub->id}", ['min_level' => 'critical'])
            ->assertStatus(403);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/bots/subscriptions/{$orgBSub->id}/test")
            ->assertStatus(403);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/bots/subscriptions/{$orgBSub->id}")
            ->assertStatus(403);

        $orgBSub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_ACTIVE, $orgBSub->status);

        // Null-org non-super-admin (with settings.manage) cannot see or manage Org A/Org B subscriptions
        $nullOrgAdmin = User::create([
            'name' => 'Null Org Admin',
            'email' => 'null-org-admin@camera.hub',
            'password' => bcrypt('password'),
            'organization_id' => null,
            'is_active' => true,
        ]);
        $nullOrgAdmin->assignRole('admin');

        $this->actingAs($nullOrgAdmin, 'sanctum')
            ->getJson('/api/bots/subscriptions')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($nullOrgAdmin, 'sanctum')
            ->patchJson("/api/bots/subscriptions/{$orgBSub->id}", ['min_level' => 'critical'])
            ->assertStatus(403);

        $this->actingAs($nullOrgAdmin, 'sanctum')
            ->deleteJson("/api/bots/subscriptions/{$orgBSub->id}")
            ->assertStatus(403);
    }

    public function test_regression_telegram_format_html_alert_does_not_leave_unclosed_tags_or_broken_entities_on_long_messages(): void
    {
        $driver = app(BotDriverManager::class)->driver('telegram');
        $integration = BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => self::TG_BOT_TOKEN,
                'webhook_secret' => self::TG_WEBHOOK_SECRET,
            ],
        ]);
        $sub = UserBotSubscription::create([
            'user_id' => $this->superAdmin->id,
            'platform' => 'telegram',
            'platform_user_id' => 'tg-long-1',
            'platform_chat_id' => 'tg-long-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $payload = new AlertPayload(
            title: 'Long Alert',
            message: str_repeat('a', 3990) . '<script>',
            level: 'warning',
            category: 'security',
            hubUrl: 'https://hub.example.test/#alerts',
            meta: ['device_id' => 'CAM-01'],
        );

        $driver->sendDirect($integration, $sub, $payload);

        Http::assertSent(function ($req) {
            $text = (string) ($req->data()['text'] ?? '');

            // Balanced <b> and <i> tags and no truncated trailing HTML entity like "&l" or "&am"
            $openB = substr_count($text, '<b>');
            $closeB = substr_count($text, '</b>');
            $openI = substr_count($text, '<i>');
            $closeI = substr_count($text, '</i>');
            $hasDanglingTag = preg_match('/<[^>]*$/', $text) === 1;
            $hasDanglingEntity = preg_match('/&[a-zA-Z0-9#]*$/', $text) === 1;

            return mb_strlen($text) <= 4096
                && $openB === $closeB
                && $openI === $closeI
                && ! $hasDanglingTag
                && ! $hasDanglingEntity;
        });

        // Also verify TelegramBotDriver::reply() truncates safely without slicing HTML entities
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 2]], 200),
        ]);
        $inbound = new \App\Services\Bots\InboundMessage('telegram', 'tg-long-1', 'tg-long-1', 'long_user', '/status', 'status');
        $driver->reply($integration, $inbound, str_repeat('&<>', 2000));

        Http::assertSent(function ($req) {
            $text = (string) ($req->data()['text'] ?? '');

            return mb_strlen($text) <= 4096
                && preg_match('/&[a-zA-Z0-9#]*$/', $text) === 0;
        });
    }

    public function test_regression_viber_send_direct_does_not_leak_non_http_hub_url_into_message_text(): void
    {
        $viber = BotIntegration::create([
            'organization_id' => $this->superAdmin->organization_id,
            'platform' => 'viber',
            'is_active' => true,
            'credentials' => ['auth_token' => self::VB_AUTH_TOKEN],
        ]);
        $sub = UserBotSubscription::create([
            'user_id' => $this->superAdmin->id,
            'platform' => 'viber',
            'platform_user_id' => 'vb-url-1',
            'platform_chat_id' => 'vb-url-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        Http::fake([
            'https://chatapi.viber.com/*' => Http::response(['status' => 0, 'status_message' => 'ok'], 200),
        ]);

        $payload = new AlertPayload(
            title: 'URL Safety Test',
            message: 'Checking non-HTTP scheme filtering.',
            level: 'info',
            category: 'system',
            hubUrl: 'javascript:alert(1)',
        );

        app(BotDriverManager::class)->driver('viber')->sendDirect($viber, $sub, $payload);

        Http::assertSent(function ($req) {
            $data = $req->data();

            return ! isset($data['keyboard'])
                && ! str_contains((string) ($data['text'] ?? ''), 'javascript:alert(1)');
        });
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
}
