<?php

namespace App\Models;

use App\Services\Bots\BotVerificationService;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Facades\Schema;

class UserRole extends Pivot
{
    protected $table = 'user_role';

    public $incrementing = false;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::deleted(function (UserRole $pivot): void {
            if (! Schema::hasTable('user_bot_subscriptions') || ! $pivot->user_id) {
                return;
            }

            $hasActiveSubscriptions = UserBotSubscription::query()
                ->where('user_id', $pivot->user_id)
                ->where('status', UserBotSubscription::STATUS_ACTIVE)
                ->exists();

            if (! $hasActiveSubscriptions) {
                return;
            }

            $user = User::with('roles')->find($pivot->user_id);
            if ($user) {
                app(BotVerificationService::class)->syncEligibilityForUser(
                    $user,
                    UserBotSubscription::REVOKED_ROLE_REMOVED
                );
            }
        });
    }
}
