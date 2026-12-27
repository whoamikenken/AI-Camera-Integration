<?php

namespace App\Policies\Concerns;

use App\Models\User;

trait ChecksTenantAccess
{
    protected function canAccessOrganization(User $user, ?int $modelOrgId, bool $allowGlobalNull = false): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $user->organization_id) {
            return true;
        }

        if ($modelOrgId === null) {
            return $allowGlobalNull;
        }

        return (int) $modelOrgId === (int) $user->organization_id;
    }
}
