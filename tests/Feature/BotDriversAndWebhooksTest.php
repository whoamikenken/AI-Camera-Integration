<?php

namespace Tests\Feature;

use App\Models\BotIntegration;
use App\Models\BotVerificationToken;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotVerificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class BotDriversAndWebhooksTest extends TestCase
{
    use RefreshDatabase;

    protected bool $disableAutoAuth = true;

    private BotVerificationService $verificationService;

    private BotDriverManager $driverManager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->verificationService = app(BotVerificationService::class);
        $this->driverManager = app(BotDriverManager::class);
    }

    public function test_telegram_webhook_rejects_invalid_or_missing_secret_and_inactive_integrations(): void
    {
        Http::fake();

        $org = Organization::firstOrFail();
        BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'HubTgBot',
            'credentials' => [
                'bot_token' => '111222:tg-secret-token',
                'webhook_secret' => 'valid-tg-secret',
            ],
        ]);

        $payload = [
            'update_id' => 1001,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 555001, 'is_bot' => false, 'username' => 'admin_user'],
                'chat' => ['id' => 555001, 'type' => 'private'],
                'text' => '/help',
            ],
        ];

        // Missing header
        $this->postJson('/api/webhooks/bots/telegram', $payload)->assertStatus(401);

        // Wrong header
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret'])
            ->postJson('/api/webhooks/bots/telegram', $payload)
            ->assertStatus(401);

        Http::assertNothingSent();

        // Inactive integration also rejects even with matching secret
        BotIntegration::where('platform', 'telegram')->update(['is_active' => false]);

        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'valid-tg-secret'])
            ->postJson('/api/webhooks/bots/telegram', $payload)
            ->assertStatus(401);
    }

    public function test_telegram_webhook_ignores_bot_messages_and_non_message_updates(): void
    {
        Http::fake();

        $org = Organization::firstOrFail();
        BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => '111222:tg-secret-token',
                'webhook_secret' => 'tg-sec-123',
            ],
        ]);

        // Bot-authored message
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-sec-123'])
            ->postJson('/api/webhooks/bots/telegram', [
                'update_id' => 1002,
                'message' => [
                    'from' => ['id' => 999, 'is_bot' => true, 'username' => 'other_bot'],
                    'chat' => ['id' => 999],
                    'text' => '/status',
                ],
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        // Non-message update (edited_message)
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-sec-123'])
            ->postJson('/api/webhooks/bots/telegram', [
                'update_id' => 1003,
                'edited_message' => [
                    'from' => ['id' => 555001, 'is_bot' => false],
                    'chat' => ['id' => 555001],
                    'text' => '/status',
                ],
            ])
            ->assertOk()
            ->assertJson(['ok' => true]);

        Http::assertNothingSent();
    }

    public function test_telegram_deep_link_verify_and_full_command_lifecycle(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'HubOpsBot',
            'credentials' => [
                'bot_token' => '111222:tg-token',
                'webhook_secret' => 'tg-secret-ok',
            ],
        ]);

        // 1. Unverified user tries /status -> rejected cleanly
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/status@HubOpsBot')
            ->assertOk();

        Http::assertSent(function ($request) {
            $data = $request->data();

            return str_contains($request->url(), '/sendMessage')
                && ($data['disable_web_page_preview'] ?? false) === true
                && ($data['parse_mode'] ?? '') === 'HTML'
                && str_contains($data['text'] ?? '', 'Account not verified');
        });

        // 2. Unverified user sends bare /start -> help instructions
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/start')
            ->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->data()['text'] ?? '', 'Settings');
        });

        // 3. Issue code and verify via /start CODE deep link
        $issued = $this->verificationService->issueCode($admin, 'telegram');
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/start ' . $issued['code'])
            ->assertOk();

        $sub = UserBotSubscription::where('platform', 'telegram')
            ->where('platform_user_id', '7001')
            ->firstOrFail();
        $this->assertSame('active', $sub->status);
        $this->assertSame($admin->id, $sub->user_id);

        // 4. /status@HubOpsBot (case-insensitive + bot suffix)
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/STATUS@HubOpsBot')
            ->assertOk();

        Http::assertSent(function ($request) use ($admin) {
            $text = $request->data()['text'] ?? '';

            return str_contains($text, $admin->name) && str_contains($text, 'Active');
        });

        // 5. /mute invalid duration -> hint; /mute 24h -> muted_until updated
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/mute 99h')->assertOk();
        $sub->refresh();
        $this->assertNull($sub->muted_until);

        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/mute 24h')->assertOk();
        $sub->refresh();
        $this->assertTrue($sub->isMuted());

        // 6. /unmute -> clears muted_until
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/unmute')->assertOk();
        $sub->refresh();
        $this->assertFalse($sub->isMuted());

        // 7. /unlink -> revokes with user_unlinked
        $this->sendTelegramUpdate('tg-secret-ok', 7001, 'admin_tg', '/unlink')->assertOk();
        $sub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub->status);
        $this->assertSame(UserBotSubscription::REVOKED_USER_UNLINKED, $sub->revoked_reason);
    }

    public function test_telegram_send_direct_html_escapes_handles_buttons_blocked_bot_429_and_register_webhook(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $integration = BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => '999:tg-token',
                'webhook_secret' => 'tg-sec-abc',
            ],
        ]);

        $sub = UserBotSubscription::create([
            'user_id' => $admin->id,
            'platform' => 'telegram',
            'platform_user_id' => '8801',
            'platform_chat_id' => '8801',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        $driver = $this->driverManager->driver('telegram');

        // 1. HTML escaping + inline keyboard button for valid http(s) URL
        Http::fake([
            'https://api.telegram.org/bot999:tg-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $payload = new AlertPayload(
            title: 'Alert <script>alert(1)</script>',
            message: 'User A & B detected',
            level: 'warning',
            category: 'security',
            hubUrl: 'https://hub.example.com/#alerts',
            meta: ['camera' => '<CAM-01>'],
        );

        $res = $driver->sendDirect($integration, $sub, $payload);
        $this->assertTrue($res->ok);

        Http::assertSent(function ($request) {
            $data = $request->data();
            $text = $data['text'] ?? '';

            return str_contains($text, '&lt;script&gt;alert(1)&lt;/script&gt;')
                && str_contains($text, 'User A &amp; B detected')
                && str_contains($text, '&lt;CAM-01&gt;')
                && ! str_contains($text, '<script>')
                && ($data['disable_web_page_preview'] ?? false) === true
                && ($data['reply_markup']['inline_keyboard'][0][0]['url'] ?? null) === 'https://hub.example.com/#alerts';
        });

        // Non-http(s) hubUrl must not emit an inline_keyboard button
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/bot999:tg-token/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 43]], 200),
        ]);

        $unsafePayload = new AlertPayload(
            title: 'Unsafe URL Test',
            message: 'Checking URL validation',
            level: 'info',
            category: 'system',
            hubUrl: 'javascript:alert(1)',
        );
        $this->assertTrue($driver->sendDirect($integration, $sub, $unsafePayload)->ok);
        Http::assertSent(function ($request) {
            $data = $request->data();

            return ! isset($data['reply_markup']);
        });

        // 2. Blocked bot via HTTP 403 and via error_code 403 / chat not found, plus 429 retry_after
        // Reset Http factory stubs before re-faking the same endpoint in the same test
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/bot999:tg-token/sendMessage' => Http::sequence()
                ->push(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403)
                ->push(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: chat not found'], 400)
                ->push(['ok' => false, 'error_code' => 429, 'description' => 'Too Many Requests', 'parameters' => ['retry_after' => 17]], 429),
        ]);

        $blocked1 = $driver->sendDirect($integration, $sub, $payload);
        $this->assertFalse($blocked1->ok);
        $this->assertTrue($blocked1->blockedBot);

        $blocked2 = $driver->sendDirect($integration, $sub, $payload);
        $this->assertFalse($blocked2->ok);
        $this->assertTrue($blocked2->blockedBot);

        $rateLimited = $driver->sendDirect($integration, $sub, $payload);
        $this->assertFalse($rateLimited->ok);
        $this->assertFalse($rateLimited->blockedBot);
        $this->assertSame(17, $rateLimited->retryAfterSeconds);

        // 3. registerWebhook success & failure
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.telegram.org/bot999:tg-token/setWebhook' => Http::sequence()
                ->push(['ok' => true, 'result' => true], 200)
                ->push(['ok' => false, 'description' => 'Invalid webhook URL'], 400),
        ]);

        $driver->registerWebhook($integration);
        $integration->refresh();
        $this->assertNotNull($integration->webhook_registered_at);
        $this->assertNull($integration->last_webhook_error);

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/setWebhook')
                && ($request->data()['secret_token'] ?? '') === 'tg-sec-abc'
                && str_ends_with($request->data()['url'] ?? '', '/api/webhooks/bots/telegram');
        });

        try {
            $driver->registerWebhook($integration);
            $this->fail('Expected RuntimeException on setWebhook failure.');
        } catch (RuntimeException $e) {
            $integration->refresh();
            $this->assertNotNull($integration->last_webhook_error);
            $this->assertStringContainsString('Invalid webhook URL', $integration->last_webhook_error);
        }
    }

    public function test_discord_ed25519_verification_ping_and_slash_commands(): void
    {
        $keypair = sodium_crypto_sign_keypair();
        $publicKeyBin = sodium_crypto_sign_publickey($keypair);
        $secretKeyBin = sodium_crypto_sign_secretkey($keypair);
        $publicKeyHex = bin2hex($publicKeyBin);

        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'discord',
            'is_active' => true,
            'bot_username' => 'HubDiscordBot',
            'credentials' => [
                'application_id' => '123456789012345678',
                'public_key' => $publicKeyHex,
                'bot_token' => 'discord-bot-token-xyz',
            ],
        ]);

        $pingBody = json_encode(['id' => '1', 'type' => 1, 'token' => 'tok-1']);
        $nowTs = (string) time();

        // 1. Invalid signature -> 401
        $this->call(
            'POST',
            '/api/webhooks/bots/discord',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => str_repeat('ab', 64),
                'HTTP_X_SIGNATURE_TIMESTAMP' => $nowTs,
            ],
            $pingBody
        )->assertStatus(401);

        // 2. Stale timestamp (> 5 min) even with valid signature -> 401
        $staleTs = (string) (time() - 400);
        $staleSig = bin2hex(sodium_crypto_sign_detached($staleTs . $pingBody, $secretKeyBin));
        $this->call(
            'POST',
            '/api/webhooks/bots/discord',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $staleSig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $staleTs,
            ],
            $pingBody
        )->assertStatus(401);

        // 3. Non-numeric timestamp -> 401
        $badTs = 'not-a-timestamp';
        $badTsSig = bin2hex(sodium_crypto_sign_detached($badTs . $pingBody, $secretKeyBin));
        $this->call(
            'POST',
            '/api/webhooks/bots/discord',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $badTsSig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $badTs,
            ],
            $pingBody
        )->assertStatus(401);

        // 4. Valid PING -> 200 {"type": 1}
        $pingSig = bin2hex(sodium_crypto_sign_detached($nowTs . $pingBody, $secretKeyBin));
        $this->call(
            'POST',
            '/api/webhooks/bots/discord',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $pingSig,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $nowTs,
            ],
            $pingBody
        )->assertOk()->assertExactJson(['type' => 1]);

        // 5. Slash command /verify code:HUB-XXXX-XX
        $issued = $this->verificationService->issueCode($admin, 'discord');
        $verifyPayload = [
            'id' => 'int-2',
            'type' => 2,
            'token' => 'tok-2',
            'guild_id' => 'guild-99',
            'channel_id' => 'guild-chan-88',
            'member' => [
                'user' => ['id' => 'disc-user-500', 'username' => 'disc_admin'],
            ],
            'data' => [
                'name' => 'verify',
                'options' => [
                    ['name' => 'code', 'type' => 3, 'value' => $issued['code']],
                ],
            ],
        ];

        $this->sendSignedDiscordWebhook($verifyPayload, $secretKeyBin)
            ->assertOk()
            ->assertJsonPath('type', 4)
            ->assertJsonPath('data.flags', 64);

        $sub = UserBotSubscription::where('platform', 'discord')
            ->where('platform_user_id', 'disc-user-500')
            ->firstOrFail();
        $this->assertSame('active', $sub->status);
        // Must NOT store guild channel_id as DM platform_chat_id
        $this->assertNull($sub->platform_chat_id);

        // 6. Slash command /mute with null option value -> defaults to 8h (null option filtered!)
        $mutePayload = [
            'id' => 'int-3',
            'type' => 2,
            'token' => 'tok-3',
            'user' => ['id' => 'disc-user-500', 'username' => 'disc_admin'],
            'data' => [
                'name' => 'mute',
                'options' => [
                    ['name' => 'duration', 'type' => 3, 'value' => null],
                ],
            ],
        ];

        $muteRes = $this->sendSignedDiscordWebhook($mutePayload, $secretKeyBin)
            ->assertOk()
            ->assertJsonPath('type', 4)
            ->assertJsonPath('data.flags', 64);

        $this->assertStringContainsString('muted for 8h', $muteRes->json('data.content'));
        $sub->refresh();
        $this->assertTrue($sub->isMuted());
    }

    public function test_discord_send_direct_opens_dm_channel_sends_embed_handles_50007_429_and_registers_commands(): void
    {
        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $integration = BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'discord',
            'is_active' => true,
            'credentials' => [
                'application_id' => '987654321',
                'public_key' => str_repeat('00', 32),
                'bot_token' => 'disc-token-123',
            ],
        ]);

        $sub = UserBotSubscription::create([
            'user_id' => $admin->id,
            'platform' => 'discord',
            'platform_user_id' => 'disc-u-1',
            'platform_chat_id' => null,
            'status' => 'active',
            'verified_at' => now(),
        ]);

        $driver = $this->driverManager->driver('discord');

        Http::fake([
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'dm-chan-777'], 200),
            'https://discord.com/api/v10/channels/dm-chan-777/messages' => Http::response(['id' => 'msg-1'], 200),
        ]);

        $payload = new AlertPayload(
            title: 'Critical Camera Offline',
            message: 'Gate 2 camera lost connectivity.',
            level: 'critical',
            category: 'device',
            hubUrl: 'https://hub.example.com/#devices',
            meta: ['device_id' => 'CAM-02'],
        );

        $res = $driver->sendDirect($integration, $sub, $payload);
        $this->assertTrue($res->ok);
        $this->assertSame('dm-chan-777', $res->resolvedChatId);

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/channels/dm-chan-777/messages')) {
                return false;
            }
            $data = $request->data();

            return ($data['embeds'][0]['color'] ?? null) === AlertPayload::DISCORD_COLORS['critical']
                && ($data['components'][0]['components'][0]['style'] ?? null) === 5
                && ($data['components'][0]['components'][0]['url'] ?? null) === 'https://hub.example.com/#devices';
        });

        // Cached DM channel skips @me/channels; test 403 code 50007 and 429 retry_after
        $sub->forceFill(['platform_chat_id' => 'dm-chan-777'])->save();

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://discord.com/api/v10/channels/dm-chan-777/messages' => Http::sequence()
                ->push(['code' => 50007, 'message' => 'Cannot send messages to this user'], 403)
                ->push(['message' => 'You are being rate limited.', 'retry_after' => 3.5], 429),
        ]);

        $blocked = $driver->sendDirect($integration, $sub, $payload);
        $this->assertFalse($blocked->ok);
        $this->assertTrue($blocked->blockedBot);

        $limited = $driver->sendDirect($integration, $sub, $payload);
        $this->assertFalse($limited->ok);
        $this->assertSame(4, $limited->retryAfterSeconds);

        // Slash command registration
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://discord.com/api/v10/applications/987654321/commands' => Http::response([], 200),
        ]);

        $driver->registerWebhook($integration);
        $integration->refresh();
        $this->assertNotNull($integration->webhook_registered_at);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $names = collect($request->data())->pluck('name')->all();

            return $names === ['help', 'verify', 'status', 'mute', 'unmute', 'unlink'];
        });
    }

    public function test_viber_disabled_by_default_hmac_verification_commands_and_send_direct(): void
    {
        Http::fake([
            'https://chatapi.viber.com/*' => Http::response(['status' => 0, 'status_message' => 'ok'], 200),
        ]);

        $admin = User::where('email', 'admin@camera.hub')->firstOrFail();
        $viber = BotIntegration::create([
            'organization_id' => $admin->organization_id,
            'platform' => 'viber',
            'credentials' => [
                'auth_token' => 'viber-auth-secret-999',
            ],
        ]);

        // Disabled by default (is_active = false)
        $this->assertFalse($viber->is_active);
        $driver = $this->driverManager->driver('viber');

        $sub = UserBotSubscription::create([
            'user_id' => $admin->id,
            'platform' => 'viber',
            'platform_user_id' => 'vb-user-1',
            'platform_chat_id' => 'vb-user-1',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        $payload = new AlertPayload(
            title: 'Viber Test',
            message: 'Testing Viber DM',
            level: 'info',
            category: 'system',
            hubUrl: 'https://hub.example.com/#alerts',
        );

        $disabledSend = $driver->sendDirect($viber, $sub, $payload);
        $this->assertFalse($disabledSend->ok);
        Http::assertNothingSent();

        $pingBody = json_encode(['event' => 'webhook', 'timestamp' => 1700000000]);
        $pingSig = hash_hmac('sha256', $pingBody, 'viber-auth-secret-999');

        // Disabled integration rejects webhook even with valid HMAC
        $this->call(
            'POST',
            '/api/webhooks/bots/viber',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VIBER_CONTENT_SIGNATURE' => $pingSig,
            ],
            $pingBody
        )->assertStatus(401);

        // Enable Viber integration, test config flag disabled too
        $viber->forceFill(['is_active' => true])->save();
        config(['bots.viber.enabled' => false]);
        $this->assertFalse($driver->sendDirect($viber, $sub, $payload)->ok);

        config(['bots.viber.enabled' => true]);

        // Invalid signature -> 401
        $this->call(
            'POST',
            '/api/webhooks/bots/viber',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VIBER_CONTENT_SIGNATURE' => 'deadbeef',
            ],
            $pingBody
        )->assertStatus(401);

        // Valid webhook ping -> 200 {"status": 0, "status_message": "ok"}
        $this->call(
            'POST',
            '/api/webhooks/bots/viber',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VIBER_CONTENT_SIGNATURE' => $pingSig,
            ],
            $pingBody
        )->assertOk()->assertExactJson(['status' => 0, 'status_message' => 'ok']);

        // conversation_started -> sends welcome + quick-reply keyboard
        $convBody = json_encode([
            'event' => 'conversation_started',
            'user' => ['id' => 'vb-user-2', 'name' => 'Viber Admin'],
        ]);
        $convSig = hash_hmac('sha256', $convBody, 'viber-auth-secret-999');

        $this->call(
            'POST',
            '/api/webhooks/bots/viber',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VIBER_CONTENT_SIGNATURE' => $convSig,
            ],
            $convBody
        )->assertOk();

        Http::assertSent(function ($request) {
            $data = $request->data();

            return ($data['receiver'] ?? '') === 'vb-user-2'
                && ($data['type'] ?? '') === 'text'
                && isset($data['keyboard']['Buttons'])
                && count($data['keyboard']['Buttons']) === 5;
        });

        // Message without leading slash: "verify HUB-XXXX-XX"
        $issued = $this->verificationService->issueCode($admin, 'viber');
        $verifyBody = json_encode([
            'event' => 'message',
            'sender' => ['id' => 'vb-user-2', 'name' => 'Viber Admin'],
            'message' => ['type' => 'text', 'text' => 'verify ' . $issued['code']],
        ]);
        $verifySig = hash_hmac('sha256', $verifyBody, 'viber-auth-secret-999');

        $this->call(
            'POST',
            '/api/webhooks/bots/viber',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_VIBER_CONTENT_SIGNATURE' => $verifySig,
            ],
            $verifyBody
        )->assertOk();

        $this->assertDatabaseHas('user_bot_subscriptions', [
            'platform' => 'viber',
            'platform_user_id' => 'vb-user-2',
            'user_id' => $admin->id,
            'status' => 'active',
        ]);

        // sendDirect uses type: 'text' + keyboard open-url (NOT rich_media)
        $res = $driver->sendDirect($viber, $sub, $payload);
        $this->assertTrue($res->ok);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return ($data['receiver'] ?? '') === 'vb-user-1'
                && ($data['type'] ?? '') === 'text'
                && ($data['keyboard']['Buttons'][0]['ActionType'] ?? '') === 'open-url'
                && ($data['keyboard']['Buttons'][0]['ActionBody'] ?? '') === 'https://hub.example.com/#alerts';
        });

        // Blocked-bot detection on Viber status 5 / 6 / receiverNotSubscribed
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://chatapi.viber.com/pa/send_message' => Http::sequence()
                ->push(['status' => 5, 'status_message' => 'receiverNotSubscribed'], 200)
                ->push(['status' => 6, 'status_message' => 'userNotSubscribed'], 200),
        ]);

        $blocked5 = $driver->sendDirect($viber, $sub, $payload);
        $this->assertFalse($blocked5->ok);
        $this->assertTrue($blocked5->blockedBot);

        $blocked6 = $driver->sendDirect($viber, $sub, $payload);
        $this->assertFalse($blocked6->ok);
        $this->assertTrue($blocked6->blockedBot);

        // registerWebhook
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://chatapi.viber.com/pa/set_webhook' => Http::response(['status' => 0, 'status_message' => 'ok'], 200),
        ]);

        $driver->registerWebhook($viber);
        $viber->refresh();
        $this->assertNotNull($viber->webhook_registered_at);
    }

    public function test_cross_org_webhook_isolation_and_continuous_auth_revocation_on_commands(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $orgA = Organization::firstOrFail();
        $orgB = Organization::create([
            'name' => 'Org B',
            'code' => 'ORG-B',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        $adminA = User::where('email', 'admin@camera.hub')->firstOrFail();

        BotIntegration::create([
            'organization_id' => $orgA->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '111:AAA', 'webhook_secret' => 'sec-org-a'],
        ]);

        BotIntegration::create([
            'organization_id' => $orgB->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => ['bot_token' => '222:BBB', 'webhook_secret' => 'sec-org-b'],
        ]);

        $issued = $this->verificationService->issueCode($adminA, 'telegram');

        // Org B webhook tries to verify Org A user's code -> rejected & token stays unconsumed
        $this->sendTelegramUpdate('sec-org-b', 8100, 'admin_a', '/verify ' . $issued['code'])
            ->assertOk();

        $token = BotVerificationToken::where('token_hash', hash('sha256', $issued['code']))->firstOrFail();
        $this->assertNull($token->consumed_at);

        // Org A webhook verifies successfully
        $this->sendTelegramUpdate('sec-org-a', 8100, 'admin_a', '/verify ' . $issued['code'])
            ->assertOk();

        $sub = UserBotSubscription::where('platform', 'telegram')
            ->where('platform_user_id', '8100')
            ->firstOrFail();
        $this->assertSame('active', $sub->status);

        // Simulate role removal directly at DB pivot level without hook, then send /status -> router revokes
        $employeeRoleId = \App\Models\Role::where('slug', 'employee')->value('id');
        \Illuminate\Support\Facades\DB::table('user_role')
            ->where('user_id', $adminA->id)
            ->update(['role_id' => $employeeRoleId]);

        $this->sendTelegramUpdate('sec-org-a', 8100, 'admin_a', '/status')
            ->assertOk();

        $sub->refresh();
        $this->assertSame(UserBotSubscription::STATUS_REVOKED, $sub->status);
        $this->assertSame(UserBotSubscription::REVOKED_ROLE_REMOVED, $sub->revoked_reason);
    }

    public function test_webhook_controller_returns_200_even_when_reply_http_call_fails(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Upstream error'], 500),
        ]);

        $org = Organization::firstOrFail();
        BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => '111222:tg-token',
                'webhook_secret' => 'tg-sec-fail-safe',
            ],
        ]);

        $this->sendTelegramUpdate('tg-sec-fail-safe', 9090, 'someone', '/help')
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_telegram_reply_truncates_before_html_escaping_without_breaking_entities(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $org = Organization::firstOrFail();
        $integration = BotIntegration::create([
            'organization_id' => $org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => '111222:tg-token',
                'webhook_secret' => 'tg-sec-reply-trunc',
            ],
        ]);

        $driver = $this->driverManager->driver('telegram');
        $inbound = new \App\Services\Bots\InboundMessage(
            platform: 'telegram',
            platformUserId: '9091',
            platformChatId: '9091',
            platformUsername: 'tester',
            text: '/help',
            command: 'help',
        );

        $longReply = str_repeat('x', 4090) . '<script>&"test"</script>';
        $driver->reply($integration, $inbound, $longReply);

        Http::assertSent(function ($request) {
            $text = (string) ($request->data()['text'] ?? '');

            return mb_strlen($text) <= 4096
                && preg_match('/&[a-zA-Z0-9#]*$/', $text) !== 1
                && ! str_contains($text, '<script>');
        });
    }

    private function sendTelegramUpdate(string $secretToken, int $userId, string $username, string $text)
    {
        return $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => $secretToken])
            ->postJson('/api/webhooks/bots/telegram', [
                'update_id' => random_int(10000, 99999),
                'message' => [
                    'message_id' => random_int(1, 9999),
                    'from' => [
                        'id' => $userId,
                        'is_bot' => false,
                        'username' => $username,
                    ],
                    'chat' => [
                        'id' => $userId,
                        'type' => 'private',
                    ],
                    'text' => $text,
                ],
            ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendSignedDiscordWebhook(array $payload, string $secretKeyBin)
    {
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = bin2hex(sodium_crypto_sign_detached($timestamp . $rawBody, $secretKeyBin));

        return $this->call(
            'POST',
            '/api/webhooks/bots/discord',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SIGNATURE_ED25519' => $signature,
                'HTTP_X_SIGNATURE_TIMESTAMP' => $timestamp,
            ],
            $rawBody
        );
    }
}
