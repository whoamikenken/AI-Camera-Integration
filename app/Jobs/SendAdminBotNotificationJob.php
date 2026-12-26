<?php

namespace App\Jobs;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;
use App\Services\Bots\AdminBotNotificationService;
use App\Services\Bots\AlertPayload;
use App\Services\Bots\BotDriverManager;
use App\Services\Bots\BotVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SendAdminBotNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $maxExceptions = 3;

    public array $backoff = [10, 30, 90];

    public function __construct(
        public readonly int $subscriptionId,
        public readonly array $payload,
        public readonly string $platform = ''
    ) {
        $this->onQueue('bot-notifications');
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(5);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        if (config('queue.default') === 'sync' || $this->job?->getConnectionName() === 'sync') {
            return [];
        }

        return [new RateLimited('bot-platform-outbound')];
    }

    public function handle(BotVerificationService $verificationService, BotDriverManager $driverManager): void
    {
        $sub = UserBotSubscription::with('user.roles')->find($this->subscriptionId);
        if (! $sub || ! $sub->isActive()) {
            return;
        }

        if (! $sub->user || ! $sub->user->is_active) {
            $verificationService->revokeSubscription($sub, UserBotSubscription::REVOKED_USER_INACTIVE, false);

            return;
        }

        if (! $verificationService->isEligibleUser($sub->user)) {
            $verificationService->revokeSubscription($sub, UserBotSubscription::REVOKED_ROLE_REMOVED, false);

            return;
        }

        $category = strtolower(trim((string) ($this->payload['category'] ?? 'system'))) ?: 'system';
        $level = strtolower(trim((string) ($this->payload['level'] ?? 'info'))) ?: 'info';

        $allowedCategories = $verificationService->allowedCategoriesForUser($sub->user);
        if (! in_array('*', $allowedCategories, true) && ! in_array($category, $allowedCategories, true)) {
            return;
        }

        if (! $sub->matchesNotification($category, $level)) {
            return;
        }

        if ($level !== 'critical' && $sub->isMuted()) {
            return;
        }

        $integration = BotIntegration::resolveForOrganization($sub->user->organization_id, $sub->platform);
        if (! $integration || ! $integration->hasRequiredCredentials()) {
            return;
        }

        $hubUrl = isset($this->payload['hub_url']) && is_string($this->payload['hub_url'])
            ? $this->payload['hub_url']
            : (isset($this->payload['action_url'])
                ? AdminBotNotificationService::resolveHubUrl((string) $this->payload['action_url'])
                : null);

        $alertPayload = new AlertPayload(
            title: (string) ($this->payload['title'] ?? 'System Alert'),
            message: (string) ($this->payload['message'] ?? ''),
            level: $level,
            category: $category,
            hubUrl: $hubUrl,
            meta: is_array($this->payload['meta'] ?? null) ? $this->payload['meta'] : [],
            timestamp: isset($this->payload['timestamp']) ? (string) $this->payload['timestamp'] : null,
        );

        $isSync = ($this->job?->getConnectionName() === 'sync')
            || ($this->job === null && config('queue.default') === 'sync');

        try {
            $result = $driverManager->driver($sub->platform)->sendDirect($integration, $sub, $alertPayload);
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 1000);
            $sub->forceFill([
                'last_delivery_status' => 'failed',
                'last_delivery_error' => $error,
            ])->save();

            Log::warning("SendAdminBotNotificationJob: Exception delivering to subscription #{$this->subscriptionId} ({$sub->platform}): {$error}");

            if (! $isSync) {
                throw $e;
            }

            return;
        }

        $chatIdUpdate = ($result->resolvedChatId !== null && $result->resolvedChatId !== '' && $sub->platform_chat_id !== $result->resolvedChatId)
            ? ['platform_chat_id' => $result->resolvedChatId]
            : [];

        if ($result->blockedBot) {
            $sub->forceFill(array_merge($chatIdUpdate, [
                'last_delivery_status' => 'failed',
                'last_delivery_error' => mb_substr((string) ($result->error ?? 'Bot blocked by user'), 0, 1000),
            ]))->save();

            $verificationService->revokeSubscription($sub, UserBotSubscription::REVOKED_BLOCKED_BOT, false);

            return;
        }

        if ($result->ok) {
            $sub->forceFill(array_merge($chatIdUpdate, [
                'last_notified_at' => now(),
                'last_delivery_status' => 'sent',
                'last_delivery_error' => null,
            ]))->save();

            return;
        }

        $error = mb_substr((string) ($result->error ?? 'Delivery failed'), 0, 1000);
        $sub->forceFill(array_merge($chatIdUpdate, [
            'last_delivery_status' => 'failed',
            'last_delivery_error' => $error,
        ]))->save();

        if ($result->retryAfterSeconds !== null && $result->retryAfterSeconds > 0 && ! $isSync) {
            $this->release($result->retryAfterSeconds);

            return;
        }

        Log::warning("SendAdminBotNotificationJob: Subscription #{$this->subscriptionId} ({$sub->platform}) failed: {$error}");

        if (! $isSync && ($result->statusCode === null || $result->statusCode >= 500 || $result->statusCode === 429)) {
            throw new RuntimeException("Bot delivery failed ({$sub->platform}): {$error}");
        }
    }
}
