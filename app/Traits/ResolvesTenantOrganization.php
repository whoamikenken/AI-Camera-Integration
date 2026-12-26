<?php

namespace App\Traits;

use Illuminate\Http\Request;

trait ResolvesTenantOrganization
{
    /**
     * Resolve the effective tenant organization ID for the current request.
     *
     * - super-admin: bypasses tenant lock; honors explicit ?organization_id= when supplied.
     * - Non-super-admin with organization_id: locked strictly to $user->organization_id.
     * - Users with null organization_id: honors explicit ?organization_id= when supplied.
     */
    protected function resolveTenantOrganizationId(Request $request, ?int $explicitOrgId = null): ?int
    {
        $user = $request->user();
        $requestedOrgId = $explicitOrgId ?? ($request->filled('organization_id') ? (int) $request->input('organization_id') : null);

        if (! $user) {
            return $requestedOrgId;
        }

        if ($user->hasRole('super-admin')) {
            return $requestedOrgId;
        }

        if ($user->organization_id) {
            return (int) $user->organization_id;
        }

        return $requestedOrgId;
    }

    /**
     * Scope a query strictly to the resolved tenant organization_id.
     */
    protected function scopeQueryToTenant($query, Request $request, string $column = 'organization_id'): void
    {
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->where($column, $tenantOrgId);
        }
    }

    /**
     * Scope a query via a relationship to the resolved tenant organization_id.
     */
    protected function scopeRelationToTenant($query, Request $request, string $relation = 'employee', string $column = 'organization_id'): void
    {
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->whereHas($relation, fn ($q) => $q->where($column, $tenantOrgId));
        }
    }

    /**
     * Scope a query to the resolved tenant organization_id OR global (NULL) records.
     */
    protected function scopeQueryToTenantOrGlobal($query, Request $request, string $column = 'organization_id'): void
    {
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->where(function ($q) use ($column, $tenantOrgId) {
                $q->where($column, $tenantOrgId)
                    ->orWhereNull($column);
            });
        }
    }

    /**
     * Check whether the authenticated user can access a resource belonging to $modelOrgId.
     */
    protected function canAccessTenantOrg(Request $request, ?int $modelOrgId, bool $allowGlobalNull = false): bool
    {
        $user = $request->user();
        if (! $user || $user->hasRole('super-admin')) {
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
