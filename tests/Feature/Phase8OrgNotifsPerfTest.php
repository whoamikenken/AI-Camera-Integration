<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Jobs\ProcessBotWebhookCommandJob;
use App\Jobs\SendAdminBotNotificationJob;
use App\Jobs\SendExternalNotificationJob;
use App\Models\AccessGroup;
use App\Models\BotIntegration;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\NotificationChannel;
use App\Models\Organization;
use App\Models\Personnel;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\AccessControlService;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\BotCommandRouter;
use App\Services\Bots\BotDriverManager;
use App\Services\ExternalNotificationService;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class Phase8OrgNotifsPerfTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->org = Organization::firstOrFail();
        Cache::flush();
    }

    // =========================================================================
    // Task 8.7: Department hierarchy & AccessControlService
    // =========================================================================

    public function test_department_children_relation_does_not_recursively_eager_load_unbounded_depth(): void
    {
        $root = Department::create(['organization_id' => $this->org->id, 'name' => 'Root', 'code' => 'D1']);
        $d2 = Department::create(['organization_id' => $this->org->id, 'name' => 'Level 2', 'code' => 'D2', 'parent_id' => $root->id]);
        $d3 = Department::create(['organization_id' => $this->org->id, 'name' => 'Level 3', 'code' => 'D3', 'parent_id' => $d2->id]);
        $d4 = Department::create(['organization_id' => $this->org->id, 'name' => 'Level 4', 'code' => 'D4', 'parent_id' => $d3->id]);
        Department::create(['organization_id' => $this->org->id, 'name' => 'Level 5', 'code' => 'D5', 'parent_id' => $d4->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $loaded = Department::with('children')->whereKey($root->id)->firstOrFail();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(2, $queries, 'Department::with("children") must run exactly 2 queries (root + direct children), not unbounded recursion.');
        $this->assertTrue($loaded->relationLoaded('children'));
        $this->assertCount(1, $loaded->children);
        $this->assertSame($d2->id, $loaded->children->first()->id);
        $this->assertFalse($loaded->children->first()->relationLoaded('children'), 'Grandchildren must NOT be recursively eager-loaded by Department::children().');
    }

    public function test_department_descendants_and_ancestors_use_cached_adjacency_map_and_invalidate_on_mutations(): void
    {
        $root = Department::create(['organization_id' => $this->org->id, 'name' => 'Root', 'code' => 'R1']);
        $d2 = Department::create(['organization_id' => $this->org->id, 'name' => 'L2', 'code' => 'R2', 'parent_id' => $root->id]);
        $d3 = Department::create(['organization_id' => $this->org->id, 'name' => 'L3', 'code' => 'R3', 'parent_id' => $d2->id]);
        $d4 = Department::create(['organization_id' => $this->org->id, 'name' => 'L4', 'code' => 'R4', 'parent_id' => $d3->id]);
        $d5 = Department::create(['organization_id' => $this->org->id, 'name' => 'L5', 'code' => 'R5', 'parent_id' => $d4->id]);

        // Cold cache: 1 query builds adjacency map
        DB::flushQueryLog();
        DB::enableQueryLog();
        $descendantsCold = $root->getDescendantIds();
        $coldQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertEqualsCanonicalizing([$d2->id, $d3->id, $d4->id, $d5->id], $descendantsCold);
        $this->assertCount(1, $coldQueries, 'Cold hierarchy map load should take exactly 1 query.');

        // Warm cache: 0 queries for getDescendantIds() and getAncestorIds()
        DB::flushQueryLog();
        DB::enableQueryLog();
        $descendantsWarm = $root->getDescendantIds();
        $ancestorIdsWarm = $d5->getAncestorIds();
        $warmQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertEqualsCanonicalizing([$d2->id, $d3->id, $d4->id, $d5->id], $descendantsWarm);
        $this->assertSame([$d4->id, $d3->id, $d2->id, $root->id], $ancestorIdsWarm);
        $this->assertCount(0, $warmQueries, 'Warm getDescendantIds() and getAncestorIds() must execute 0 SQL queries.');

        // getAncestors() fetches all ancestor models in a single batched WHERE id IN (...) query
        DB::flushQueryLog();
        DB::enableQueryLog();
        $ancestors = $d5->getAncestors();
        $ancestorModelQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $ancestorModelQueries, 'getAncestors() must hydrate all ancestors in 1 batched query instead of N recursive queries.');
        $this->assertSame([$d4->id, $d3->id, $d2->id, $root->id], $ancestors->pluck('id')->all());

        // Cache invalidates on Department::saved (create & reparent)
        $d6 = Department::create(['organization_id' => $this->org->id, 'name' => 'L6', 'code' => 'R6', 'parent_id' => $d5->id]);
        $this->assertContains($d6->id, $root->getDescendantIds());

        $d4->update(['parent_id' => $root->id]);
        $this->assertSame([$d4->id, $root->id], $d5->getAncestorIds());

        // Cache invalidates on Department::deleted (soft delete)
        $d6->delete();
        $this->assertNotContains($d6->id, $root->getDescendantIds());

        // Cache invalidates on Department::restored
        $d6->restore();
        $this->assertContains($d6->id, $root->getDescendantIds());

        // Soft-deleted intermediate parent stops ancestor traversal cleanly
        $d4->delete();
        $this->assertSame([], $d5->getAncestorIds());
        $this->assertCount(0, $d5->getAncestors());
    }

    public function test_access_control_service_resolves_deep_department_hierarchy_without_n_plus_1_or_schema_checks(): void
    {
        $root = Department::create(['organization_id' => $this->org->id, 'name' => 'HQ', 'code' => 'HQ']);
        $d2 = Department::create(['organization_id' => $this->org->id, 'name' => 'Div', 'code' => 'DIV', 'parent_id' => $root->id]);
        $d3 = Department::create(['organization_id' => $this->org->id, 'name' => 'Branch', 'code' => 'BR', 'parent_id' => $d2->id]);
        $d4 = Department::create(['organization_id' => $this->org->id, 'name' => 'Team', 'code' => 'TM', 'parent_id' => $d3->id]);
        $d5 = Department::create(['organization_id' => $this->org->id, 'name' => 'Squad', 'code' => 'SQ', 'parent_id' => $d4->id]);

        $device = Device::create([
            'device_id' => 'DEV-HIER-01',
            'name' => 'HQ Gate',
            'ip_address' => '192.168.50.10',
            'is_active' => true,
        ]);

        $group = AccessGroup::create([
            'name' => 'HQ Zone',
            'code' => 'ZONE-HQ',
            'is_active' => true,
        ]);
        $group->devices()->attach($device->id);
        $group->departments()->attach($root->id);

        $personnel = Personnel::create([
            'name' => 'Deep Tree Employee',
            'customize_id' => 77001,
            'person_type' => 0,
        ]);
        Employee::create([
            'organization_id' => $this->org->id,
            'personnel_id' => $personnel->id,
            'department_id' => $d5->id,
            'employee_code' => 'EMP-HIER-1',
            'first_name' => 'Deep',
            'last_name' => 'Employee',
            'employment_status' => 'active',
        ]);

        $service = app(AccessControlService::class);

        // Warm hierarchy map
        Department::getHierarchyMap();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $authorized = $service->getAuthorizedDevicesForPersonnel($personnel);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $authorized);
        $this->assertSame($device->id, $authorized->first()->id);

        $deptQueries = array_filter($queries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'from "departments"') || str_contains(strtolower($q['query']), 'from `departments`'));
        $schemaQueries = array_filter($queries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'sqlite_master') || str_contains(strtolower($q['query']), 'information_schema'));

        $this->assertCount(0, $deptQueries, 'Warm AccessControlService::getAuthorizedDevicesForPersonnel must not query departments table recursively.');
        $this->assertCount(0, $schemaQueries, 'Hot path must not run Schema::hasTable() metadata queries.');

        // Also verify getAuthorizedPersonnelForGroup resolves deep descendants via cached adjacency map
        DB::flushQueryLog();
        DB::enableQueryLog();
        $authorizedPersonnel = $service->getAuthorizedPersonnelForGroup($group);
        $groupQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertTrue($authorizedPersonnel->contains('id', $personnel->id));
        $groupDeptScans = array_filter($groupQueries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'where "parent_id"'));
        $this->assertCount(0, $groupDeptScans, 'getAuthorizedPersonnelForGroup must not execute recursive parent_id department queries.');
    }

    // =========================================================================
    // Task 8.12: Async BotWebhookController dispatch for non-Discord platforms
    // =========================================================================

    public function test_telegram_and_viber_webhooks_dispatch_queued_job_asynchronously_without_blocking_http(): void
    {
        Queue::fake([ProcessBotWebhookCommandJob::class]);
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 10]], 200),
            'https://chatapi.viber.com/*' => Http::response(['status' => 0, 'status_message' => 'ok'], 200),
        ]);

        $tgIntegration = BotIntegration::create([
            'organization_id' => $this->org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'bot_username' => 'AsyncTgBot',
            'credentials' => [
                'bot_token' => '111:tg-async-token',
                'webhook_secret' => 'tg-async-secret',
            ],
        ]);

        $vbIntegration = BotIntegration::create([
            'organization_id' => $this->org->id,
            'platform' => 'viber',
            'is_active' => true,
            'credentials' => [
                'auth_token' => 'vb-async-auth-token',
            ],
        ]);

        // 1. Telegram webhook returns 200 immediately and queues job without outbound HTTP
        $this->withHeaders(['X-Telegram-Bot-Api-Secret-Token' => 'tg-async-secret'])
            ->postJson('/api/webhooks/bots/telegram', [
                'update_id' => 9001,
                'message' => [
                    'from' => ['id' => 55501, 'is_bot' => false, 'username' => 'async_admin'],
                    'chat' => ['id' => 55501, 'type' => 'private'],
                    'text' => '/help',
                ],
            ])
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        // 2. Viber webhook returns 200 immediately and queues job without outbound HTTP
        $viberBody = json_encode([
            'event' => 'message',
            'sender' => ['id' => 'vb-async-user', 'name' => 'Viber Admin'],
            'message' => ['type' => 'text', 'text' => 'help'],
        ]);
        $viberSig = hash_hmac('sha256', $viberBody, 'vb-async-auth-token');

        $this->call('POST', '/api/webhooks/bots/viber', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_VIBER_CONTENT_SIGNATURE' => $viberSig,
        ], $viberBody)
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        Http::assertNothingSent();

        /** @var array<int, ProcessBotWebhookCommandJob> $pushedJobs */
        $pushedJobs = [];
        Queue::assertPushedOn('bot-notifications', ProcessBotWebhookCommandJob::class, function (ProcessBotWebhookCommandJob $job) use (&$pushedJobs): bool {
            $pushedJobs[] = $job;

            return true;
        });
        $this->assertCount(2, $pushedJobs);

        $tgJob = collect($pushedJobs)->firstWhere('platform', 'telegram');
        $vbJob = collect($pushedJobs)->firstWhere('platform', 'viber');

        $this->assertNotNull($tgJob);
        $this->assertSame($tgIntegration->id, $tgJob->integrationId);
        $this->assertSame('help', $tgJob->inboundData['command']);

        $this->assertNotNull($vbJob);
        $this->assertSame($vbIntegration->id, $vbJob->integrationId);
        $this->assertSame('help', $vbJob->inboundData['command']);

        // Executing the queued jobs dispatches the actual outbound HTTP replies
        $tgJob->handle(app(BotDriverManager::class), app(BotCommandRouter::class));
        $vbJob->handle(app(BotDriverManager::class), app(BotCommandRouter::class));

        Http::assertSentCount(2);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot111:tg-async-token/sendMessage'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'chatapi.viber.com/pa/send_message'));
    }

    public function test_discord_webhook_remains_synchronous_without_queueing_job(): void
    {
        Queue::fake([ProcessBotWebhookCommandJob::class]);

        $keypair = sodium_crypto_sign_keypair();
        $publicKeyHex = bin2hex(sodium_crypto_sign_publickey($keypair));
        $secretKeyBin = sodium_crypto_sign_secretkey($keypair);

        BotIntegration::create([
            'organization_id' => $this->org->id,
            'platform' => 'discord',
            'is_active' => true,
            'credentials' => [
                'application_id' => '999888777',
                'public_key' => $publicKeyHex,
                'bot_token' => 'dc-sync-token',
            ],
        ]);

        $body = json_encode([
            'id' => 'int-sync-1',
            'type' => 2,
            'token' => 'tok-sync-1',
            'user' => ['id' => 'disc-u-1', 'username' => 'disc_user'],
            'data' => ['name' => 'help', 'options' => []],
        ]);
        $ts = (string) time();
        $sig = bin2hex(sodium_crypto_sign_detached($ts . $body, $secretKeyBin));

        $this->call('POST', '/api/webhooks/bots/discord', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SIGNATURE_ED25519' => $sig,
            'HTTP_X_SIGNATURE_TIMESTAMP' => $ts,
        ], $body)
            ->assertOk()
            ->assertJsonPath('type', 4)
            ->assertJsonPath('data.flags', 64);

        Queue::assertNothingPushed();
    }

    // =========================================================================
    // Task 8.13: Schema::hasTable removal, caching + invalidation, bulk insert
    // =========================================================================

    public function test_external_notification_service_caches_active_channels_avoids_schema_checks_and_invalidates(): void
    {
        Queue::fake([SendExternalNotificationJob::class]);

        $channel = NotificationChannel::create([
            'organization_id' => $this->org->id,
            'name' => 'Ops Discord',
            'driver' => 'discord',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://discord.com/api/webhooks/100/secret'],
            'categories' => ['security'],
            'min_level' => 'warning',
        ]);

        // Cold dispatch: 1 query, zero Schema::hasTable queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dispatched1 = ExternalNotificationService::dispatchForNotification('Alert 1', 'Body', 'warning', 'security');
        $coldQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(1, $dispatched1);
        $this->assertCount(1, $coldQueries);
        $schemaQueries = array_filter($coldQueries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'sqlite_master') || str_contains(strtolower($q['query']), 'information_schema'));
        $this->assertCount(0, $schemaQueries);

        // Warm dispatch: 0 queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dispatched2 = ExternalNotificationService::dispatchForNotification('Alert 2', 'Body', 'warning', 'security');
        $warmQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(1, $dispatched2);
        $this->assertCount(0, $warmQueries, 'Warm ExternalNotificationService dispatch must use cached channels with 0 SQL queries.');

        // Mutating is_active invalidates cache immediately
        $channel->update(['is_active' => false]);
        $dispatched3 = ExternalNotificationService::dispatchForNotification('Alert 3', 'Body', 'warning', 'security');
        $this->assertSame(0, $dispatched3);

        // Creating a new active channel invalidates cache immediately
        $channel2 = NotificationChannel::create([
            'organization_id' => $this->org->id,
            'name' => 'Ops Slack',
            'driver' => 'slack',
            'is_active' => true,
            'config' => ['webhook_url' => 'https://hooks.slack.com/services/T/B/X'],
            'categories' => ['all'],
            'min_level' => 'info',
        ]);
        $dispatched4 = ExternalNotificationService::dispatchForNotification('Alert 4', 'Body', 'info', 'system');
        $this->assertSame(1, $dispatched4);

        // Deleting channel invalidates cache
        $channel2->delete();
        $dispatched5 = ExternalNotificationService::dispatchForNotification('Alert 5', 'Body', 'info', 'system');
        $this->assertSame(0, $dispatched5);
    }

    public function test_admin_bot_notification_service_eliminates_n_plus_1_and_schema_checks_with_cache_invalidation(): void
    {
        Queue::fake([SendAdminBotNotificationJob::class]);

        $orgIntegration = BotIntegration::create([
            'organization_id' => $this->org->id,
            'platform' => 'telegram',
            'is_active' => true,
            'credentials' => [
                'bot_token' => '123:tg-bulk-token',
                'webhook_secret' => 'tg-bulk-secret',
            ],
        ]);

        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $subs = [];
        for ($i = 1; $i <= 10; $i++) {
            $user = User::create([
                'name' => "Bot Admin {$i}",
                'email' => "bot-admin-{$i}@camera.hub",
                'password' => bcrypt('password'),
                'organization_id' => $this->org->id,
                'is_active' => true,
            ]);
            $user->roles()->attach($adminRole->id);

            $subs[] = UserBotSubscription::create([
                'user_id' => $user->id,
                'platform' => 'telegram',
                'platform_user_id' => "tg-bulk-{$i}",
                'platform_chat_id' => "tg-bulk-{$i}",
                'status' => UserBotSubscription::STATUS_ACTIVE,
                'categories' => ['all'],
                'min_level' => 'info',
                'verified_at' => now(),
            ]);
        }

        // Cold dispatch across 10 subscribers: bounded O(1) queries (no 10x BotIntegration::resolveForOrganization N+1, no Schema::hasTable)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dispatchedCold = AdminBotNotificationService::dispatchForNotification('Bulk Bot Alert', 'Testing fan-out.', 'warning', 'security');
        $coldQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(10, $dispatchedCold);
        $this->assertLessThanOrEqual(4, count($coldQueries), 'Cold dispatch for 10 subscribers must run <= 4 queries (subscriptions + users + roles + integrations), got ' . count($coldQueries));

        $schemaQueries = array_filter($coldQueries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'sqlite_master') || str_contains(strtolower($q['query']), 'information_schema'));
        $this->assertCount(0, $schemaQueries, 'AdminBotNotificationService must not execute Schema::hasTable() queries.');

        // Warm dispatch: 0 SQL queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $dispatchedWarm = AdminBotNotificationService::dispatchForNotification('Warm Bot Alert', 'Cached fan-out.', 'warning', 'security');
        $warmQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(10, $dispatchedWarm);
        $this->assertCount(0, $warmQueries, 'Warm AdminBotNotificationService dispatch must execute 0 SQL queries.');

        // Subscription mute mutation invalidates subscription cache
        $subs[0]->forceFill(['muted_until' => now()->addHours(2)])->save();
        $this->assertSame(9, AdminBotNotificationService::dispatchForNotification('Muted Test', 'Warning.', 'warning', 'security'));
        $this->assertSame(10, AdminBotNotificationService::dispatchForNotification('Critical Test', 'Bypasses mute.', 'critical', 'security'));

        // BotIntegration deactivation invalidates integration cache
        $orgIntegration->forceFill(['is_active' => false])->save();
        $this->assertSame(0, AdminBotNotificationService::dispatchForNotification('Disabled Bot', 'No active integration.', 'critical', 'security'));
    }

    public function test_notification_service_notify_roles_bulk_inserts_rows_in_single_query(): void
    {
        Event::fake([NotificationCreated::class]);
        Queue::fake([SendExternalNotificationJob::class, SendAdminBotNotificationJob::class]);

        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $createdUserIds = [];
        for ($i = 1; $i <= 25; $i++) {
            $user = User::create([
                'name' => "Notif Admin {$i}",
                'email' => "notif-admin-{$i}@camera.hub",
                'password' => bcrypt('password'),
                'organization_id' => $this->org->id,
                'is_active' => true,
            ]);
            $user->roles()->attach($adminRole->id);
            $createdUserIds[] = $user->id;
        }

        // Warm empty external/bot caches so we isolate NotificationService::notifyRoles SQL cleanly
        ExternalNotificationService::dispatchForNotification('Warm', 'Warm');
        AdminBotNotificationService::dispatchForNotification('Warm', 'Warm');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $count = NotificationService::notifyRoles(
            ['admin'],
            'Bulk Role Notification',
            'This should be inserted in a single bulk SQL statement.',
            'info',
            'system',
            '/dashboard',
            ['batch' => true]
        );

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertGreaterThanOrEqual(25, $count);

        $insertQueries = array_filter($queries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'insert into') && str_contains(strtolower($q['query']), 'notifications'));
        $this->assertCount(1, $insertQueries, 'NotificationService::notifyRoles() must bulk-insert notification rows in 1 SQL INSERT query.');

        $storedCount = DB::table('notifications')
            ->whereIn('notifiable_id', $createdUserIds)
            ->count();
        $this->assertSame(25, $storedCount);

        Event::assertDispatched(NotificationCreated::class, $count);
    }
}
