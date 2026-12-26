<?php

namespace App\Observers;

use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\Bots\BotVerificationService;
use Illuminate\Support\Facades\Schema;

class UserObserver
{
    public function updated(User $user): void
    {
        if (! $user->wasChanged('is_active') || $user->is_active) {
            return;
        }

        if (! Schema::hasTable('user_bot_subscriptions')) {
            return;
        }

        $hasActive = UserBotSubscription::query()
            ->where('user_id', $user->id)
            ->active()
            ->exists();

        if (! $hasActive) {
            return;
        }

        app(BotVerificationService::class)->revokeUserSubscriptions(
            $user,
            UserBotSubscription::REVOKED_USER_INACTIVE,
            sendNotice: true
        );
    }

    public function deleting(User $user): void
    {
        if (! Schema::hasTable('user_bot_subscriptions')) {
            return;
        }

        $hasActive = UserBotSubscription::query()
            ->where('user_id', $user->id)
            ->active()
            ->exists();

        if (! $hasActive) {
            return;
        }

        app(BotVerificationService::class)->revokeUserSubscriptions(
            $user,
            UserBotSubscription::REVOKED_USER_INACTIVE,
            sendNotice: false
        );
    }
}
