<?php

namespace App\Services\Bots;

use App\Models\BotIntegration;
use App\Models\UserBotSubscription;

class BotCommandRouter
{
    public function __construct(private readonly BotVerificationService $verificationService)
    {
    }

    public function handle(BotIntegration $integration, InboundMessage $inbound): string
    {
        $command = $inbound->command !== null ? strtolower(trim($inbound->command)) : null;

        if ($command === 'help' || $command === 'start') {
            return $this->helpMessage();
        }

        if ($command === 'verify') {
            $code = trim((string) ($inbound->args[0] ?? ''));
            if ($code === '') {
                return 'Please provide your pairing code: /verify HUB-XXXX-XX. Generate one in Hub → Settings → Alert Channels → Link My Admin Account.';
            }

            $result = $this->verificationService->verifyCode(
                platform: $inbound->platform,
                platformUserId: $inbound->platformUserId,
                code: $code,
                platformChatId: $inbound->platformChatId,
                platformUsername: $inbound->platformUsername,
                integration: $integration,
            );

            return $result['message'];
        }

        $subscription = UserBotSubscription::query()
            ->with('user.roles')
            ->where('platform', $inbound->platform)
            ->where('platform_user_id', $inbound->platformUserId)
            ->active()
            ->first();

        if (! $subscription) {
            return '🔒 Account not verified. Generate a pairing code in the Hub under Settings → Alert Channels and send /verify HUB-XXXX-XX.';
        }

        if (! $this->verificationService->isEligibleUser($subscription->user)) {
            $reason = (! $subscription->user || ! $subscription->user->is_active)
                ? UserBotSubscription::REVOKED_USER_INACTIVE
                : UserBotSubscription::REVOKED_ROLE_REMOVED;

            $this->verificationService->revokeSubscription($subscription, $reason, sendNotice: false);

            return '⚠️ Your Hub admin access is no longer active. Subscription revoked.';
        }

        $expectedIntegration = BotIntegration::resolveForOrganization(
            $subscription->user->organization_id,
            $inbound->platform
        );
        if ($expectedIntegration === null || $expectedIntegration->id !== $integration->id) {
            return '🔒 This bot integration does not match your organization\'s active bot configuration.';
        }

        return match ($command) {
            'status' => $this->handleStatus($subscription),
            'mute' => $this->handleMute($subscription, $inbound->args[0] ?? null),
            'unmute' => $this->handleUnmute($subscription),
            'unlink' => $this->handleUnlink($subscription),
            default => "Unknown command. Available commands: /status, /mute [1h|8h|24h], /unmute, /unlink, /help.",
        };
    }

    private function helpMessage(): string
    {
        return implode("\n", [
            '🛡️ Intelligent AI Camera Hub — Admin Bot',
            'To link your account and receive personal system alerts:',
            '1. Open Hub → Settings → Alert Channels → Link My Admin Account.',
            '2. Generate a 10-minute pairing code.',
            '3. Send /verify HUB-XXXX-XX here.',
            '',
            'Available commands after verification: /status, /mute [1h|8h|24h], /unmute, /unlink',
        ]);
    }

    private function handleStatus(UserBotSubscription $subscription): string
    {
        $user = $subscription->user;
        $roles = $user->roles->pluck('slug')->values()->all();
        $roleList = ! empty($roles) ? implode(', ', $roles) : 'none';

        $allowed = $this->verificationService->allowedCategoriesForUser($user);
        $subscribed = $subscription->categories ?: ['all'];

        $allowedLabel = in_array('*', $allowed, true) ? 'all (*)' : implode(', ', $allowed);
        $subscribedLabel = implode(', ', $subscribed);

        $muteState = $subscription->isMuted()
            ? 'Muted until ' . $subscription->muted_until->copy()->timezone('Asia/Manila')->format('Y-m-d H:i') . ' (Asia/Manila)'
            : 'Active';

        return implode("\n", [
            "✅ Linked Hub Account: {$user->name} ({$user->email})",
            "• Roles: {$roleList}",
            "• Allowed Categories: {$allowedLabel}",
            "• Subscribed Categories: {$subscribedLabel}",
            "• Min Severity: {$subscription->min_level}",
            "• Delivery State: {$muteState}",
        ]);
    }

    private function handleMute(UserBotSubscription $subscription, ?string $durationArg): string
    {
        $duration = strtolower(trim((string) ($durationArg ?? '8h')));
        if ($duration === '') {
            $duration = '8h';
        }

        $hours = match ($duration) {
            '1h' => 1,
            '8h' => 8,
            '24h' => 24,
            default => null,
        };

        if ($hours === null) {
            return 'Invalid mute duration. Usage: /mute [1h|8h|24h] (defaults to 8h).';
        }

        $until = now()->addHours($hours);
        $subscription->forceFill(['muted_until' => $until])->save();

        $formattedUntil = $until->copy()->timezone('Asia/Manila')->format('Y-m-d H:i');

        return "🔕 Alerts muted for {$hours}h (until {$formattedUntil} Asia/Manila). Note: critical alerts still bypass mute.";
    }

    private function handleUnmute(UserBotSubscription $subscription): string
    {
        $subscription->forceFill(['muted_until' => null])->save();

        return '🔔 Alerts unmuted. You will now receive all matching Hub notifications.';
    }

    private function handleUnlink(UserBotSubscription $subscription): string
    {
        $this->verificationService->revokeSubscription(
            $subscription,
            UserBotSubscription::REVOKED_USER_UNLINKED,
            sendNotice: false
        );

        return '✅ Unlinked. You will no longer receive Hub DMs on this account.';
    }
}
