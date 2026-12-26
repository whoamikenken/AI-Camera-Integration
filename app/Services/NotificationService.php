<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Models\User;
use App\Services\Bots\AdminBotNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    /**
     * Send a database + real-time notification to a single user.
     */
    public static function notifyUser(
        User|int $user,
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = []
    ): ?array {
        $userId = $user instanceof User ? $user->id : $user;
        if (! $userId) {
            return null;
        }

        $id = (string) Str::uuid();
        $now = now();
        $payload = [
            'title' => $title,
            'message' => $message,
            'level' => $level,
            'category' => $category,
            'action_url' => $actionUrl,
            'meta' => $meta,
        ];

        $row = [
            'id' => $id,
            'type' => 'App\\Notifications\\SystemNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode($payload),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        try {
            DB::table('notifications')->insert($row);
        } catch (\Throwable $e) {
            Log::warning("NotificationService: Failed to persist notification for user {$userId}: {$e->getMessage()}");
            return null;
        }

        $normalized = [
            'id' => $id,
            'user_id' => $userId,
            'notifiable_id' => $userId,
            'type' => $row['type'],
            'title' => $title,
            'message' => $message,
            'level' => $level,
            'category' => $category,
            'action_url' => $actionUrl,
            'meta' => $meta,
            'data' => $payload,
            'read_at' => null,
            'created_at' => $now->toISOString(),
        ];

        try {
            event(new NotificationCreated($normalized));
        } catch (\Throwable $e) {
            Log::debug("NotificationService: Broadcast skipped for user {$userId}: {$e->getMessage()}");
        }

        return $normalized;
    }

    /**
     * Send a notification to all unique users holding any of the given role slugs.
     */
    public static function notifyRoles(
        array $roleSlugs,
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = [],
        ?array $extraUserIds = null
    ): int {
        $userIds = collect();

        if (! empty($roleSlugs)) {
            $roleUserIds = DB::table('user_role')
                ->join('roles', 'roles.id', '=', 'user_role.role_id')
                ->whereIn('roles.slug', $roleSlugs)
                ->pluck('user_role.user_id');
            $userIds = $userIds->merge($roleUserIds);
        }

        if (! empty($extraUserIds)) {
            $userIds = $userIds->merge(array_filter($extraUserIds));
        }

        $uniqueIds = $userIds->unique()->values();
        if ($uniqueIds->isEmpty()) {
            return 0;
        }

        $count = 0;
        foreach ($uniqueIds as $uid) {
            if (self::notifyUser((int) $uid, $title, $message, $level, $category, $actionUrl, $meta)) {
                $count++;
            }
        }

        // Fan out admin-targeted notifications to active external channels (Discord, Telegram, Slack, Teams, Webhook)
        $targetsAdmin = in_array('super-admin', $roleSlugs, true) || in_array('admin', $roleSlugs, true);
        if ($targetsAdmin) {
            ExternalNotificationService::dispatchForNotification($title, $message, $level, $category, $actionUrl, $meta);
        }

        $eligibleBotRoles = config('bots.eligible_roles', ['super-admin', 'admin', 'hr-manager', 'security']);
        $targetsBots = $targetsAdmin || ! empty(array_intersect($roleSlugs, $eligibleBotRoles));
        if ($targetsBots) {
            AdminBotNotificationService::dispatchForNotification(
                $title,
                $message,
                $level,
                $category,
                $actionUrl,
                $meta,
                $targetsAdmin ? null : $roleSlugs
            );
        }

        return $count;
    }

    /**
     * Convenience helper to notify super-admin and admin users.
     */
    public static function notifyAdmins(
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = []
    ): int {
        return self::notifyRoles(['super-admin', 'admin'], $title, $message, $level, $category, $actionUrl, $meta);
    }

    /**
     * Send a role notification only if the throttle lock key has not fired recently.
     */
    public static function notifyRolesThrottled(
        string $lockKey,
        int $ttlSeconds,
        array $roleSlugs,
        string $title,
        string $message,
        string $level = 'info',
        string $category = 'system',
        ?string $actionUrl = null,
        array $meta = [],
        ?array $extraUserIds = null
    ): int {
        try {
            if (! Cache::add("notif_throttle:{$lockKey}", true, $ttlSeconds)) {
                return 0;
            }
        } catch (\Throwable $e) {
            // If cache store is unavailable, proceed without throttling
        }

        return self::notifyRoles($roleSlugs, $title, $message, $level, $category, $actionUrl, $meta, $extraUserIds);
    }
}
