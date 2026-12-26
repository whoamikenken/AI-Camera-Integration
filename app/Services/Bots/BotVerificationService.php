<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\BotVerificationToken;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\AuditService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

class BotVerificationService
{
    public const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(private readonly BotDriverManager $driverManager)
    {
    }

    public function isEligibleUser(?User $user): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        $user->loadMissing('roles');

        return $user->hasRole(config('bots.eligible_roles', ['super-admin', 'admin', 'hr-manager', 'security']));
    }

    /**
     * @return array<int, string>
     */
    public function allowedCategoriesForUser(User $user): array
    {
        $user->loadMissing('roles');
        $roleCategories = config('bots.role_categories', []);
        $allowed = [];

        foreach ($user->roles->pluck('slug') as $slug) {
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
     * @return array{code: string, platform: string, expires_at: string, ttl_seconds: int, deep_link: ?string}
     *
     * @throws AuthorizationException
     */
    public function issueCode(User $user, string $platform, ?string $ipAddress = null): array
    {
        $normalizedPlatform = strtolower(trim($platform));

        if (! $this->isEligibleUser($user)) {
            throw new AuthorizationException('You do not have an eligible admin role to link a bot account.');
        }

        if (! in_array($normalizedPlatform, config('bots.platforms', BotIntegration::PLATFORMS), true)) {
            throw new InvalidArgumentException("Unsupported bot platform: {$platform}");
        }

        // Invalidate any prior unconsumed tokens for (user_id, platform)
        BotVerificationToken::query()
            ->where('user_id', $user->id)
            ->where('platform', $normalizedPlatform)
            ->whereNull('consumed_at')
            ->delete();

        $plainCode = $this->generatePlainCode();
        $ttlMinutes = max(1, (int) config('bots.verification_ttl_minutes', 10));
        $expiresAt = now()->addMinutes($ttlMinutes);

        $token = BotVerificationToken::create([
            'user_id' => $user->id,
            'platform' => $normalizedPlatform,
            'token_hash' => hash('sha256', $plainCode),
            'expires_at' => $expiresAt,
            'created_ip' => $ipAddress,
            'created_at' => now(),
        ]);

        AuditService::log(
            'bot.code_issued',
            $token,
            "Issued bot verification code for {$normalizedPlatform}",
            newValues: [
                'user_id' => $user->id,
                'platform' => $normalizedPlatform,
                'expires_at' => $expiresAt->toISOString(),
            ],
            orgId: $user->organization_id
        );

        $deepLink = null;
        if ($normalizedPlatform === BotIntegration::PLATFORM_TELEGRAM) {
            $integration = BotIntegration::resolveForOrganization(
                $user->organization_id,
                BotIntegration::PLATFORM_TELEGRAM
            );
            $botUsername = trim((string) ($integration?->bot_username ?? ''));
            if ($botUsername !== '') {
                $deepLink = 'https://t.me/' . ltrim($botUsername, '@') . '?start=' . $plainCode;
            }
        }

        return [
            'code' => $plainCode,
            'platform' => $normalizedPlatform,
            'expires_at' => $expiresAt->toISOString(),
            'ttl_seconds' => $ttlMinutes * 60,
            'deep_link' => $deepLink,
        ];
    }

    /**
     * @return array{ok: bool, reason: ?string, message: string, subscription: ?UserBotSubscription}
     */
    public function verifyCode(
        string $platform,
        string $platformUserId,
        string $code,
        ?string $platformChatId = null,
        ?string $platformUsername = null,
        ?BotIntegration $integration = null
    ): array {
        $normalizedPlatform = strtolower(trim($platform));
        $normalizedUserId = trim($platformUserId);
        $rateKey = "bot_verify:{$normalizedPlatform}:{$normalizedUserId}";
        $maxAttempts = max(1, (int) config('bots.verify_max_attempts', 5));
        $decaySeconds = max(60, (int) config('bots.verify_decay_seconds', 900));

        if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
            AuditService::log(
                'bot.rate_limited',
                null,
                "Bot verification rate-limited for {$normalizedPlatform}:{$normalizedUserId}",
                newValues: [
                    'platform' => $normalizedPlatform,
                    'platform_user_id' => $normalizedUserId,
                ]
            );

            return [
                'ok' => false,
                'reason' => 'rate_limited',
                'message' => 'Too many failed verification attempts. Please wait 15 minutes before trying again.',
                'subscription' => null,
            ];
        }

        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            RateLimiter::hit($rateKey, $decaySeconds);
            AuditService::log(
                'bot.verify_failed',
                null,
                'Bot verification failed: empty code',
                newValues: [
                    'platform' => $normalizedPlatform,
                    'platform_user_id' => $normalizedUserId,
                    'reason' => 'invalid_code',
                ]
            );

            return [
                'ok' => false,
                'reason' => 'invalid_code',
                'message' => 'Invalid or expired verification code. Please generate a new code in the Hub.',
                'subscription' => null,
            ];
        }

        $hash = hash('sha256', $normalizedCode);

        return DB::transaction(function () use (
            $hash,
            $normalizedPlatform,
            $normalizedUserId,
            $platformChatId,
            $platformUsername,
            $integration,
            $rateKey,
            $decaySeconds
        ): array {
            $token = BotVerificationToken::with('user')->where('token_hash', $hash)->first();

            $failureReason = null;
            if (! $token) {
                $failureReason = 'invalid_code';
            } elseif ($token->platform !== $normalizedPlatform) {
                $failureReason = 'platform_mismatch';
            } elseif ($token->consumed_at !== null) {
                $failureReason = 'already_used';
            } elseif (! $token->expires_at->isFuture()) {
                $failureReason = 'expired';
            }

            if ($failureReason !== null) {
                RateLimiter::hit($rateKey, $decaySeconds);
                AuditService::log(
                    'bot.verify_failed',
                    $token,
                    "Bot verification failed ({$failureReason})",
                    newValues: [
                        'user_id' => $token?->user_id,
                        'platform' => $normalizedPlatform,
                        'platform_user_id' => $normalizedUserId,
                        'reason' => $failureReason,
                    ],
                    orgId: $token?->user?->organization_id
                );

                return [
                    'ok' => false,
                    'reason' => $failureReason,
                    'message' => 'Verification failed: invalid, expired, or mismatched code. Please generate a new code in the Hub.',
                    'subscription' => null,
                ];
            }

            $user = User::with('roles')->find($token->user_id);
            if (! $this->isEligibleUser($user)) {
                RateLimiter::hit($rateKey, $decaySeconds);
                AuditService::log(
                    'bot.verify_failed',
                    $token,
                    'Bot verification failed (ineligible_user)',
                    newValues: [
                        'user_id' => $user?->id,
                        'platform' => $normalizedPlatform,
                        'platform_user_id' => $normalizedUserId,
                        'reason' => 'ineligible_user',
                    ],
                    orgId: $user?->organization_id
                );

                return [
                    'ok' => false,
                    'reason' => 'ineligible_user',
                    'message' => 'Verification failed: your Hub account is inactive or lacks an eligible admin role.',
                    'subscription' => null,
                ];
            }

            if ($integration !== null) {
                $expectedIntegration = BotIntegration::resolveForOrganization($user->organization_id, $normalizedPlatform);
                if ($expectedIntegration === null || $expectedIntegration->id !== $integration->id) {
                    RateLimiter::hit($rateKey, $decaySeconds);
                    AuditService::log(
                        'bot.verify_failed',
                        $token,
                        'Bot verification failed (integration_mismatch)',
                        newValues: [
                            'user_id' => $user->id,
                            'platform' => $normalizedPlatform,
                            'platform_user_id' => $normalizedUserId,
                            'integration_id' => $integration->id,
                            'reason' => 'integration_mismatch',
                        ],
                        orgId: $user->organization_id
                    );

                    return [
                        'ok' => false,
                        'reason' => 'integration_mismatch',
                        'message' => 'Verification failed: this code belongs to another organization bot.',
                        'subscription' => null,
                    ];
                }
            }

            $affected = BotVerificationToken::query()
                ->where('id', $token->id)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->update([
                    'consumed_at' => now(),
                    'consumed_by_platform_user_id' => $normalizedUserId,
                ]);

            if ($affected !== 1) {
                RateLimiter::hit($rateKey, $decaySeconds);
                AuditService::log(
                    'bot.verify_failed',
                    $token,
                    'Bot verification failed (concurrent consumption)',
                    newValues: [
                        'user_id' => $user->id,
                        'platform' => $normalizedPlatform,
                        'platform_user_id' => $normalizedUserId,
                        'reason' => 'already_used',
                    ],
                    orgId: $user->organization_id
                );

                return [
                    'ok' => false,
                    'reason' => 'already_used',
                    'message' => 'Verification failed: this code has already been used.',
                    'subscription' => null,
                ];
            }

            $existingPlatformSub = UserBotSubscription::query()
                ->where('platform', $normalizedPlatform)
                ->where('platform_user_id', $normalizedUserId)
                ->first();

            $movedFromUserId = ($existingPlatformSub && $existingPlatformSub->user_id !== $user->id)
                ? $existingPlatformSub->user_id
                : null;

            // Enforce at most 1 active subscription per (user_id, platform)
            $otherUserSubs = UserBotSubscription::query()
                ->where('user_id', $user->id)
                ->where('platform', $normalizedPlatform)
                ->where('platform_user_id', '!=', $normalizedUserId)
                ->active()
                ->get();

            foreach ($otherUserSubs as $otherSub) {
                $this->revokeSubscription($otherSub, UserBotSubscription::REVOKED_ADMIN_REVOKED, sendNotice: false);
            }

            $subscription = UserBotSubscription::updateOrCreate(
                [
                    'platform' => $normalizedPlatform,
                    'platform_user_id' => $normalizedUserId,
                ],
                [
                    'user_id' => $user->id,
                    'platform_chat_id' => $platformChatId,
                    'platform_username' => $platformUsername,
                    'status' => UserBotSubscription::STATUS_ACTIVE,
                    'revoked_reason' => null,
                    'categories' => ['all'],
                    'min_level' => 'info',
                    'muted_until' => null,
                    'verified_at' => now(),
                    'last_delivery_error' => null,
                ]
            );

            RateLimiter::clear($rateKey);

            AuditService::log(
                'bot.verified',
                $subscription,
                "Verified {$normalizedPlatform} subscription for {$user->name}",
                newValues: [
                    'user_id' => $user->id,
                    'platform' => $normalizedPlatform,
                    'platform_user_id' => $normalizedUserId,
                    'moved_from_user_id' => $movedFromUserId,
                ],
                orgId: $user->organization_id
            );

            return [
                'ok' => true,
                'reason' => null,
                'message' => "✅ Verified as {$user->name}. You will now receive Hub alerts.",
                'subscription' => $subscription->fresh('user.roles'),
            ];
        });
    }

    public function revokeSubscription(
        UserBotSubscription $subscription,
        string $reason,
        bool $sendNotice = false
    ): UserBotSubscription {
        if (! $subscription->isActive() && $subscription->revoked_reason === $reason) {
            return $subscription;
        }

        $subscription->forceFill([
            'status' => UserBotSubscription::STATUS_REVOKED,
            'revoked_reason' => $reason,
        ])->save();

        $subUser = $subscription->relationLoaded('user')
            ? $subscription->user
            : $subscription->user()->first();

        AuditService::log(
            'bot.revoked',
            $subscription,
            "Revoked {$subscription->platform} bot subscription ({$reason})",
            newValues: [
                'user_id' => $subscription->user_id,
                'platform' => $subscription->platform,
                'platform_user_id' => $subscription->platform_user_id,
                'reason' => $reason,
            ],
            orgId: $subUser?->organization_id
        );

        if ($sendNotice && $subUser) {
            $this->sendBestEffortRevocationNotice($subscription, $subUser, $reason);
        }

        return $subscription;
    }

    public function revokeUserSubscriptions(User $user, string $reason, bool $sendNotice = true): int
    {
        $subs = UserBotSubscription::query()
            ->where('user_id', $user->id)
            ->active()
            ->get();

        $count = 0;
        foreach ($subs as $sub) {
            $this->revokeSubscription($sub, $reason, $sendNotice);
            $count++;
        }

        return $count;
    }

    public function syncEligibilityForUser(
        User $user,
        string $reason = UserBotSubscription::REVOKED_ROLE_REMOVED
    ): int {
        $user->load('roles');

        if (! $this->isEligibleUser($user)) {
            $resolvedReason = ! $user->is_active
                ? UserBotSubscription::REVOKED_USER_INACTIVE
                : $reason;

            return $this->revokeUserSubscriptions($user, $resolvedReason, sendNotice: true);
        }

        return 0;
    }

    private function generatePlainCode(): string
    {
        $alphabet = self::CODE_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;

        $part1 = '';
        for ($i = 0; $i < 4; $i++) {
            $part1 .= $alphabet[random_int(0, $maxIndex)];
        }

        $part2 = '';
        for ($i = 0; $i < 2; $i++) {
            $part2 .= $alphabet[random_int(0, $maxIndex)];
        }

        return "HUB-{$part1}-{$part2}";
    }

    private function sendBestEffortRevocationNotice(UserBotSubscription $subscription, User $user, string $reason): void
    {
        try {
            $integration = BotIntegration::resolveForOrganization($user->organization_id, $subscription->platform);
            if (! $integration || ! $integration->hasRequiredCredentials()) {
                return;
            }

            $payload = new AlertPayload(
                title: 'Access Revoked',
                message: "⚠️ Your Hub alert access has been revoked ({$reason}).",
                level: 'warning',
                category: 'system',
            );

            $this->driverManager->driver($subscription->platform)->sendDirect($integration, $subscription, $payload);
        } catch (\Throwable $e) {
            Log::debug("BotVerificationService: Best-effort revocation notice skipped: {$e->getMessage()}");
        }
    }
}
