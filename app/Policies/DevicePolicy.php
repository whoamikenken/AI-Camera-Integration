<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAccess;

class DevicePolicy
{
    use ChecksTenantAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(['devices.view', 'devices.manage']);
    }

    public function view(User $user, Device $device): bool
    {
        return $user->hasPermission(['devices.view', 'devices.manage', 'devices.audit'])
            && $this->canAccessOrganization($user, $device->organization_id, true);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('devices.manage');
    }

    public function update(User $user, Device $device): bool
    {
        return $user->hasPermission('devices.manage')
            && $this->canAccessOrganization($user, $device->organization_id, true);
    }

    public function delete(User $user, Device $device): bool
    {
        return $user->hasPermission('devices.delete')
            && $this->canAccessOrganization($user, $device->organization_id, true);
    }

    public function manage(User $user, Device $device): bool
    {
        return $user->hasPermission('devices.manage')
            && $this->canAccessOrganization($user, $device->organization_id, true);
    }

    public function audit(User $user, Device $device): bool
    {
        return $user->hasPermission(['devices.view', 'devices.audit', 'devices.manage'])
            && $this->canAccessOrganization($user, $device->organization_id, true);
    }
}
