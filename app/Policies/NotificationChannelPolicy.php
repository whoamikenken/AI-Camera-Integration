<?php

namespace App\Policies;

use App\Models\NotificationChannel;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAccess;

class NotificationChannelPolicy
{
    use ChecksTenantAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(['settings.view', 'settings.manage']);
    }

    public function view(User $user, NotificationChannel $channel): bool
    {
        return $user->hasPermission(['settings.view', 'settings.manage'])
            && $this->canAccessOrganization($user, $channel->organization_id, false);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('settings.manage');
    }

    public function update(User $user, NotificationChannel $channel): bool
    {
        return $user->hasPermission('settings.manage')
            && $this->canAccessOrganization($user, $channel->organization_id, false);
    }

    public function delete(User $user, NotificationChannel $channel): bool
    {
        return $user->hasPermission('settings.manage')
            && $this->canAccessOrganization($user, $channel->organization_id, false);
    }

    public function test(User $user, NotificationChannel $channel): bool
    {
        return $user->hasPermission('settings.manage')
            && $this->canAccessOrganization($user, $channel->organization_id, false);
    }
}
