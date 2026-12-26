<?php

namespace App\Services\Bots;

use App\Jobs\SendAdminBotNotificationJob;
use App\Models\BotIntegration;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Models\UserRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AdminBotNotificationService
{
    public const ACTIVE_SUBSCRIPTIONS_CACHE_KEY = 'admin_bots:active_subscriptions';

    public const ACTIVE_INTEGRATIONS_CACHE_KEY = 'admin_bots:active_integrations';

    public const CACHE_TTL_SECONDS = 60;

    private static ?int $registeredDispatcherId = null;

    public static function invalidateCache(): void
    {
        self::invalidateSubscriptionsCache();
        self::invalidateIntegrationsCache();
    }

    public static function invalidateSubscriptionsCache(): void
    {
        try {
            Cache::forget(self::ACTIVE_SUBSCRIPTIONS_CACHE_KEY);
        } catch (\Throwable $e) {
            Log::debug("AdminBotNotificationService: Skipped subscription cache invalidation: {$e->getMessage()}");
        }
    }

    public static function invalidateIntegrationsCache(): void
    {
        try {
            Cache::forget(self::ACTIVE_INTEGRATIONS_CACHE_KEY);
        } catch (\Throwable $e) {
            Log::debug("AdminBotNotificationService: Skipped integration cache invalidation: {$e->getMessage()}");
        }
    }

    /**
     * Fan out a Hub notification as personal DMs to verified, active, eligible bot subscribers.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>|null  $targetRoleSlugs
     */
    public static function dispatchForNotification(
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = [],
        ?array $targetRoleSlugs = null
    ): int {
        self::ensureCacheInvalidationListeners();

        try {
            $subscriptions = self::getActiveSubscriptions();
        } catch (\Throwable $e) {
            Log::debug("AdminBotNotificationService: Skipped subscription lookup: {$e->getMessage()}");

            return 0;
        }

        if (empty($subscriptions)) {
            return 0;
        }

        try {
            $integrationsMap = self::getActiveIntegrationsMap();
        } catch (\Throwable $e) {
            Log::debug("AdminBotNotificationService: Skipped integration lookup: {$e->getMessage()}");

            return 0;
        }

        $normalizedLevel = strtolower(trim($level ?: 'info')) ?: 'info';
        $normalizedCategory = strtolower(trim($category ?: 'system')) ?: 'system';

        $payload = [
            'title' => mb_substr($title, 0, 256),
            'message' => mb_substr($message, 0, 4000),
            'level' => $normalizedLevel,
            'category' => $normalizedCategory,
            'hub_url' => self::resolveHubUrl($actionUrl),
            'meta' => AlertPayload::sanitizeMeta($meta),
            'timestamp' => now()->toISOString(),
        ];

        $eligibleRoles = config('bots.eligible_roles', ['super-admin', 'admin', 'hr-manager', 'security']);
        $roleCategories = config('bots.role_categories', []);
        $verificationService = null;
        $dispatched = 0;

        foreach ($subscriptions as $entry) {
            $roleSlugs = $entry['user_role_slugs'];
            $isEligible = $entry['user_exists']
                && $entry['user_is_active']
                && ! empty(array_intersect($eligibleRoles, $roleSlugs));

            if (! $isEligible) {
                $reason = (! $entry['user_exists'] || ! $entry['user_is_active'])
                    ? UserBotSubscription::REVOKED_USER_INACTIVE
                    : UserBotSubscription::REVOKED_ROLE_REMOVED;

                $verificationService ??= app(BotVerificationService::class);
                $subscriptionModel = UserBotSubscription::find($entry['id']);
                if ($subscriptionModel) {
                    $verificationService->revokeSubscription($subscriptionModel, $reason, sendNotice: false);
                }

                continue;
            }

            if ($targetRoleSlugs !== null && empty(array_intersect($targetRoleSlugs, $roleSlugs))) {
                continue;
            }

            $allowedCategories = self::allowedCategoriesForRoleSlugs($roleSlugs, $roleCategories);
            if (! in_array('*', $allowedCategories, true) && ! in_array($normalizedCategory, $allowedCategories, true)) {
                continue;
            }

            if (! self::entryMatchesNotification($entry, $normalizedCategory, $normalizedLevel)) {
                continue;
            }

            $isMuted = $entry['muted_until'] !== null && Carbon::parse($entry['muted_until'])->isFuture();
            if ($normalizedLevel !== 'critical' && $isMuted) {
                continue;
            }

            if (! self::hasReadyIntegration($integrationsMap, $entry['user_organization_id'], $entry['platform'])) {
                continue;
            }

            try {
                SendAdminBotNotificationJob::dispatch($entry['id'], $payload, $entry['platform'])
                    ->onQueue('bot-notifications');
                $dispatched++;
            } catch (\Throwable $e) {
                Log::warning("AdminBotNotificationService: Failed to queue subscription #{$entry['id']}: {$e->getMessage()}");
            }
        }

        return $dispatched;
    }

    public static function resolveHubUrl(?string $actionUrl): string
    {
        $baseUrl = rtrim((string) config('bots.public_base_url', 'http://localhost:8000'), '/');
        $trimmed = trim((string) ($actionUrl ?? ''));

        if ($trimmed === '') {
            return $baseUrl . '/';
        }

        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'http://') || str_starts_with($lower, 'https://')) {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '#')) {
            return $baseUrl . '/' . $trimmed;
        }

        if (str_starts_with($trimmed, '/')) {
            return $baseUrl . $trimmed;
        }

        return $baseUrl . '/';
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     user_id: int,
     *     platform: string,
     *     categories: ?array,
     *     min_level: string,
     *     muted_until: ?string,
     *     user_exists: bool,
     *     user_is_active: bool,
     *     user_organization_id: ?int,
     *     user_role_slugs: array<int, string>
     * }>
     */
    private static function getActiveSubscriptions(): array
    {
        $loader = static function (): array {
            return UserBotSubscription::query()
                ->with(['user:id,organization_id,is_active', 'user.roles:id,slug'])
                ->active()
                ->get(['id', 'user_id', 'platform', 'status', 'categories', 'min_level', 'muted_until'])
                ->map(static fn (UserBotSubscription $sub): array => [
                    'id' => (int) $sub->id,
                    'user_id' => (int) $sub->user_id,
                    'platform' => strtolower(trim((string) $sub->platform)),
                    'categories' => is_array($sub->categories) ? $sub->categories : null,
                    'min_level' => (string) ($sub->min_level ?: 'info'),
                    'muted_until' => $sub->muted_until?->toISOString(),
                    'user_exists' => $sub->user !== null,
                    'user_is_active' => (bool) ($sub->user?->is_active ?? false),
                    'user_organization_id' => $sub->user?->organization_id !== null ? (int) $sub->user->organization_id : null,
                    'user_role_slugs' => $sub->user
                        ? $sub->user->roles->pluck('slug')->map(static fn ($s) => (string) $s)->values()->all()
                        : [],
                ])
                ->all();
        };

        try {
            $cached = Cache::remember(
                self::ACTIVE_SUBSCRIPTIONS_CACHE_KEY,
                self::CACHE_TTL_SECONDS,
                $loader
            );

            return is_array($cached) ? $cached : [];
        } catch (\Throwable $e) {
            return $loader();
        }
    }

    /**
     * Preload and cache active bot integration readiness keyed by platform => [orgId|'global' => ['id' => int, 'has_credentials' => bool]].
     * Sensitive credentials are never placed in cache.
     *
     * @return array<string, array<int|string, array{id: int, has_credentials: bool}>>
     */
    private static function getActiveIntegrationsMap(): array
    {
        $loader = static function (): array {
            $map = [];
            $nonEmpty = static fn (mixed $v): bool => is_string($v) && trim($v) !== '';

            $integrations = BotIntegration::query()
                ->active()
                ->orderBy('id')
                ->get(['id', 'organization_id', 'platform', 'is_active', 'credentials']);

            foreach ($integrations as $integration) {
                $platform = strtolower(trim((string) $integration->platform));
                $key = $integration->organization_id !== null ? (int) $integration->organization_id : 'global';

                if (isset($map[$platform][$key])) {
                    continue;
                }

                $creds = is_array($integration->credentials) ? $integration->credentials : [];
                $hasCreds = match ($platform) {
                    BotIntegration::PLATFORM_TELEGRAM => $nonEmpty($creds['bot_token'] ?? null)
                        && $nonEmpty($creds['webhook_secret'] ?? null),
                    BotIntegration::PLATFORM_DISCORD => $nonEmpty($creds['application_id'] ?? null)
                        && $nonEmpty($creds['public_key'] ?? null)
                        && $nonEmpty($creds['bot_token'] ?? null),
                    BotIntegration::PLATFORM_VIBER => $nonEmpty($creds['auth_token'] ?? null),
                    default => false,
                };

                $map[$platform][$key] = [
                    'id' => (int) $integration->id,
                    'has_credentials' => $hasCreds,
                ];
            }

            return $map;
        };

        try {
            $cached = Cache::remember(
                self::ACTIVE_INTEGRATIONS_CACHE_KEY,
                self::CACHE_TTL_SECONDS,
                $loader
            );

            return is_array($cached) ? $cached : [];
        } catch (\Throwable $e) {
            return $loader();
        }
    }

    /**
     * @param  array<string, array<int|string, array{id: int, has_credentials: bool}>>  $integrationsMap
     */
    private static function hasReadyIntegration(array $integrationsMap, ?int $organizationId, string $platform): bool
    {
        $normalized = strtolower(trim($platform));
        if ($normalized === BotIntegration::PLATFORM_VIBER && ! config('bots.viber.enabled', true)) {
            return false;
        }

        $platformMap = $integrationsMap[$normalized] ?? null;
        if (! is_array($platformMap)) {
            return false;
        }

        if ($organizationId !== null && array_key_exists($organizationId, $platformMap)) {
            return (bool) $platformMap[$organizationId]['has_credentials'];
        }

        if (array_key_exists('global', $platformMap)) {
            return (bool) $platformMap['global']['has_credentials'];
        }

        return false;
    }

    /**
     * @param  array<int, string>  $roleSlugs
     * @param  array<string, array<int, string>>  $roleCategories
     * @return array<int, string>
     */
    private static function allowedCategoriesForRoleSlugs(array $roleSlugs, array $roleCategories): array
    {
        $allowed = [];

        foreach ($roleSlugs as $slug) {
            $mapped = $roleCategories[$slug] ?? null;
            if (! is_array($mapped)) {
                continue;
            }

            if (in_array('*', $mapped, true)) {
                return ['*'];
            }

            foreach ($mapped as $category) {
                $normalized = strtolower(trim((string) $category));
                if ($normalized !== '') {
                    $allowed[] = $normalized;
                }
            }
        }

        return array_values(array_unique($allowed));
    }

    /**
     * @param  array{categories: ?array, min_level: string}  $entry
     */
    private static function entryMatchesNotification(array $entry, string $category, string $level): bool
    {
        $eventRank = UserBotSubscription::LEVEL_RANK[strtolower($level ?: 'info')] ?? 1;
        $minRank = UserBotSubscription::LEVEL_RANK[strtolower($entry['min_level'] ?: 'info')] ?? 1;

        if ($eventRank < $minRank) {
            return false;
        }

        $categories = ! empty($entry['categories']) ? $entry['categories'] : ['all'];
        $lowerCategories = array_map(static fn ($item): string => strtolower((string) $item), $categories);

        if (in_array('all', $lowerCategories, true)) {
            return true;
        }

        return in_array(strtolower($category), $lowerCategories, true);
    }

    private static function ensureCacheInvalidationListeners(): void
    {
        $dispatcher = UserBotSubscription::getEventDispatcher();
        if ($dispatcher === null) {
            return;
        }

        $dispatcherId = spl_object_id($dispatcher);
        if (self::$registeredDispatcherId === $dispatcherId) {
            return;
        }
        self::$registeredDispatcherId = $dispatcherId;

        UserBotSubscription::saved(static function (UserBotSubscription $sub): void {
            if (
                $sub->wasRecentlyCreated
                || $sub->wasChanged(['status', 'categories', 'min_level', 'muted_until', 'user_id', 'platform'])
            ) {
                self::invalidateSubscriptionsCache();
            }
        });
        UserBotSubscription::deleted(static fn () => self::invalidateSubscriptionsCache());

        User::saved(static function (User $user): void {
            if ($user->wasChanged(['is_active', 'organization_id'])) {
                self::invalidateSubscriptionsCache();
            }
        });
        User::deleted(static fn () => self::invalidateSubscriptionsCache());

        UserRole::saved(static fn () => self::invalidateSubscriptionsCache());
        UserRole::deleted(static fn () => self::invalidateSubscriptionsCache());

        BotIntegration::saved(static function (BotIntegration $integration): void {
            if (
                $integration->wasRecentlyCreated
                || $integration->wasChanged(['is_active', 'platform', 'organization_id', 'credentials'])
            ) {
                self::invalidateIntegrationsCache();
            }
        });
        BotIntegration::deleted(static fn () => self::invalidateIntegrationsCache());
    }
}
