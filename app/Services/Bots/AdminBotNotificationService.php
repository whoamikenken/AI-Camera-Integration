<?php

namespace App\Services\Bots;

use App\Jobs\SendAdminBotNotificationJob;
use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AdminBotNotificationService
{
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
        try {
            if (! Schema::hasTable('user_bot_subscriptions') || ! Schema::hasTable('bot_integrations')) {
                return 0;
            }

            $subscriptions = UserBotSubscription::with('user.roles')->active()->get();
        } catch (\Throwable $e) {
            Log::debug("AdminBotNotificationService: Skipped subscription lookup: {$e->getMessage()}");

            return 0;
        }

        if ($subscriptions->isEmpty()) {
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

        $verificationService = app(BotVerificationService::class);
        $dispatched = 0;

        foreach ($subscriptions as $subscription) {
            if (! $subscription->user || ! $verificationService->isEligibleUser($subscription->user)) {
                $reason = (! $subscription->user || ! $subscription->user->is_active)
                    ? UserBotSubscription::REVOKED_USER_INACTIVE
                    : UserBotSubscription::REVOKED_ROLE_REMOVED;

                $verificationService->revokeSubscription($subscription, $reason, sendNotice: false);

                continue;
            }

            if ($targetRoleSlugs !== null && ! $subscription->user->hasRole($targetRoleSlugs)) {
                continue;
            }

            $allowedCategories = $verificationService->allowedCategoriesForUser($subscription->user);
            if (! in_array('*', $allowedCategories, true) && ! in_array($normalizedCategory, $allowedCategories, true)) {
                continue;
            }

            if (! $subscription->matchesNotification($normalizedCategory, $normalizedLevel)) {
                continue;
            }

            if ($normalizedLevel !== 'critical' && $subscription->isMuted()) {
                continue;
            }

            $integration = BotIntegration::resolveForOrganization(
                $subscription->user->organization_id,
                $subscription->platform
            );
            if (! $integration || ! $integration->hasRequiredCredentials()) {
                continue;
            }

            try {
                SendAdminBotNotificationJob::dispatch($subscription->id, $payload, $subscription->platform)
                    ->onQueue('bot-notifications');
                $dispatched++;
            } catch (\Throwable $e) {
                Log::warning("AdminBotNotificationService: Failed to queue subscription #{$subscription->id}: {$e->getMessage()}");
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
}
