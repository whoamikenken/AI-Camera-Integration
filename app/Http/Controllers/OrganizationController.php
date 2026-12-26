<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Location;
use App\Models\Organization;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    use ResolvesTenantOrganization;

    private function rejectForeignOrganizationRequest(Request $request, ?int $explicitOrgId = null): ?JsonResponse
    {
        $user = $request->user();
        $targetOrgId = $explicitOrgId ?? ($request->filled('organization_id') ? (int) $request->input('organization_id') : null);
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id && $targetOrgId !== null && $targetOrgId !== (int) $user->organization_id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to another organization.',
            ], 403);
        }

        return null;
    }

    private function resolveOrganizationId(Request $request, ?int $orgId = null): int
    {
        $resolved = $this->resolveTenantOrganizationId($request, $orgId) ?? $request->user()?->organization_id;
        if ($resolved) {
            return (int) $resolved;
        }

        $org = Organization::first();
        if ($org) {
            return $org->id;
        }

        $newOrg = Organization::create([
            'name' => 'Default Organization',
            'code' => 'DEFAULT-ORG',
            'timezone' => 'Asia/Manila',
            'is_active' => true,
        ]);

        return $newOrg->id;
    }

    // =========================================================================
    // Organizations Endpoints
    // =========================================================================

    public function index(Request $request): JsonResponse
    {
        if ($resp = $this->rejectForeignOrganizationRequest($request)) {
            return $resp;
        }

        $query = Organization::withCount(['locations', 'departments', 'devices', 'users']);
        $this->scopeQueryToTenant($query, $request, 'id');
        $orgs = $query->get();

        return response()->json([
            'success' => true,
            'data' => $orgs,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:128',
            'code' => 'required|string|max:64|unique:organizations,code',
            'logo' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'timezone' => 'nullable|string|max:64',
            'settings' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $org = Organization::create([
            'name' => $validated['name'],
            'code' => $validated['code'],
            'logo' => $validated['logo'] ?? null,
            'address' => $validated['address'] ?? null,
            'timezone' => $validated['timezone'] ?? 'Asia/Manila',
            'settings' => $validated['settings'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Organization created successfully.',
            'data' => $org,
        ], 201);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $organization->id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access to organization.'], 403);
        }

        $organization->load(['locations', 'departments', 'designations']);

        return response()->json([
            'success' => true,
            'data' => $organization,
        ]);
    }

    public function update(Request $request, Organization $organization): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $organization->id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to update another organization.'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:128',
            'code' => 'sometimes|required|string|max:64|unique:organizations,code,'.$organization->id,
            'logo' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'timezone' => 'nullable|string|max:64',
            'settings' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $organization->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Organization updated successfully.',
            'data' => $organization,
        ]);
    }

    public function destroy(Request $request, Organization $organization): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $organization->id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete another organization.'], 403);
        }

        $hasActiveUsers = $organization->users()->where('is_active', true)->exists();
        $hasEmployees = $organization->employees()->whereNull('deleted_at')->exists();
        $hasDevices = $organization->devices()->exists();
        $hasDepartments = $organization->departments()->exists();

        if ($hasActiveUsers || $hasEmployees || $hasDevices || $hasDepartments) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete organization with active users, employees, devices, or departments.',
            ], 422);
        }

        $organization->delete();

        return response()->json([
            'success' => true,
            'message' => 'Organization deleted successfully.',
        ]);
    }

    // =========================================================================
    // Locations Endpoints
    // =========================================================================

    public function listLocations(Request $request): JsonResponse
    {
        if ($resp = $this->rejectForeignOrganizationRequest($request)) {
            return $resp;
        }

        $query = Location::with('organization:id,name,code')
            ->select(['id', 'organization_id', 'name', 'code', 'address', 'timezone', 'coordinates', 'is_active', 'created_at', 'updated_at']);

        $this->scopeQueryToTenant($query, $request);

        $perPage = (int) $request->query('per_page', 50);

        return response()->json($query->orderBy('name')->paginate($perPage));
    }

    public function storeLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|exists:organizations,id',
            'name' => 'required|string|max:128',
            'code' => 'nullable|string|max:64',
            'address' => 'nullable|string',
            'timezone' => 'nullable|string|max:64',
            'coordinates' => 'nullable|string|max:64',
            'is_active' => 'nullable|boolean',
        ]);

        if ($resp = $this->rejectForeignOrganizationRequest($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null)) {
            return $resp;
        }

        $orgId = $this->resolveOrganizationId($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null);

        $location = Location::create([
            'organization_id' => $orgId,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'address' => $validated['address'] ?? null,
            'timezone' => $validated['timezone'] ?? null,
            'coordinates' => $validated['coordinates'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Location created successfully.',
            'data' => $location,
        ], 201);
    }

    public function showLocation(Request $request, Location $location): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $location->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access to location outside your organization.'], 403);
        }

        $location->load(['organization', 'devices']);

        return response()->json([
            'success' => true,
            'data' => $location,
        ]);
    }

    public function updateLocation(Request $request, Location $location): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $location->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to update location outside your organization.'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:128',
            'code' => 'nullable|string|max:64',
            'address' => 'nullable|string',
            'timezone' => 'nullable|string|max:64',
            'coordinates' => 'nullable|string|max:64',
            'is_active' => 'nullable|boolean',
        ]);

        $location->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Location updated successfully.',
            'data' => $location,
        ]);
    }

    public function destroyLocation(Request $request, Location $location): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $location->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete location outside your organization.'], 403);
        }

        if ($location->devices()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete location with attached devices. Please reassign devices first.',
            ], 422);
        }

        $location->delete();

        return response()->json([
            'success' => true,
            'message' => 'Location deleted successfully.',
        ]);
    }

    // =========================================================================
    // Departments Endpoints (with Tree & Cycle Guard)
    // =========================================================================

    public function listDepartments(Request $request): JsonResponse
    {
        if ($resp = $this->rejectForeignOrganizationRequest($request)) {
            return $resp;
        }

        $query = Department::with([
            'parent:id,name,code',
            'children:id,name,code,parent_id',
        ])->select(['id', 'organization_id', 'name', 'code', 'parent_id', 'head_id', 'description', 'is_active', 'created_at', 'updated_at']);

        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('search')) {
            $term = $request->search;
            $like = \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($term, $like) {
                $q->where('name', $like, "%{$term}%")
                    ->orWhere('code', $like, "%{$term}%");
            });
        }

        if ($request->boolean('all')) {
            return response()->json([
                'data' => $query->orderBy('name')->limit(1000)->get(),
            ]);
        }

        $perPage = min((int) $request->query('per_page', 50), 1000);

        return response()->json($query->orderBy('name')->paginate($perPage));
    }

    public function departmentTree(Request $request): JsonResponse
    {
        if ($resp = $this->rejectForeignOrganizationRequest($request)) {
            return $resp;
        }

        $query = Department::whereNull('parent_id')
            ->with(['children.children.children']);

        $this->scopeQueryToTenant($query, $request);

        $tree = $query->orderBy('name')->get();

        return response()->json([
            'success' => true,
            'data' => $tree,
        ]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|exists:organizations,id',
            'name' => 'required|string|max:128',
            'code' => 'nullable|string|max:64',
            'parent_id' => 'nullable|exists:departments,id',
            'head_id' => 'nullable|integer',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($resp = $this->rejectForeignOrganizationRequest($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null)) {
            return $resp;
        }

        $orgId = $this->resolveOrganizationId($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null);

        if (! empty($validated['parent_id'])) {
            $parent = Department::find($validated['parent_id']);
            if ($parent && (int) $parent->organization_id !== (int) $orgId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent department must belong to the same organization.',
                ], 422);
            }
        }

        $department = Department::create([
            'organization_id' => $orgId,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'parent_id' => $validated['parent_id'] ?? null,
            'head_id' => $validated['head_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Department created successfully.',
            'data' => $department,
        ], 201);
    }

    public function showDepartment(Request $request, Department $department): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $department->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access to department outside your organization.'], 403);
        }

        $department->load(['organization', 'parent', 'children']);

        return response()->json([
            'success' => true,
            'data' => $department,
        ]);
    }

    public function updateDepartment(Request $request, Department $department): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $department->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to update department outside your organization.'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:128',
            'code' => 'nullable|string|max:64',
            'parent_id' => 'nullable|exists:departments,id',
            'head_id' => 'nullable|integer',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        // Circular Dependency & Organization Isolation Guard
        if (array_key_exists('parent_id', $validated) && $validated['parent_id']) {
            $parent = Department::find($validated['parent_id']);
            if ($parent && (int) $parent->organization_id !== (int) $department->organization_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent department must belong to the same organization.',
                ], 422);
            }

            if ($department->id == $validated['parent_id']) {
                return response()->json([
                    'success' => false,
                    'message' => 'A department cannot be its own parent.',
                ], 422);
            }

            if (in_array((int) $validated['parent_id'], $department->getDescendantIds(), true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Circular dependency detected: cannot set parent to one of its sub-departments.',
                ], 422);
            }
        }

        $department->update($validated);
        $department->load(['parent', 'children']);

        return response()->json([
            'success' => true,
            'message' => 'Department updated successfully.',
            'data' => $department,
        ]);
    }

    public function destroyDepartment(Request $request, Department $department): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $department->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete department outside your organization.'], 403);
        }

        if ($department->children()->count() > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete department with active sub-departments. Reassign or delete children first.',
            ], 422);
        }

        if ($department->employees()->whereNull('deleted_at')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete department with active employees assigned. Reassign employees first.',
            ], 422);
        }

        $department->delete();

        return response()->json([
            'success' => true,
            'message' => 'Department deleted successfully.',
        ]);
    }

    // =========================================================================
    // Designations Endpoints
    // =========================================================================

    public function listDesignations(Request $request): JsonResponse
    {
        if ($resp = $this->rejectForeignOrganizationRequest($request)) {
            return $resp;
        }

        $query = Designation::with('organization:id,name,code')
            ->select(['id', 'organization_id', 'name', 'code', 'level', 'description', 'is_active', 'created_at', 'updated_at']);

        $this->scopeQueryToTenant($query, $request);

        $perPage = (int) $request->query('per_page', 50);

        return response()->json($query->orderBy('level')->orderBy('name')->paginate($perPage));
    }

    public function storeDesignation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|exists:organizations,id',
            'name' => 'required|string|max:128',
            'code' => 'nullable|string|max:64',
            'level' => 'nullable|integer|min:1|max:10',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        if ($resp = $this->rejectForeignOrganizationRequest($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null)) {
            return $resp;
        }

        $orgId = $this->resolveOrganizationId($request, isset($validated['organization_id']) ? (int) $validated['organization_id'] : null);

        $designation = Designation::create([
            'organization_id' => $orgId,
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'level' => $validated['level'] ?? 1,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Designation created successfully.',
            'data' => $designation,
        ], 201);
    }

    public function showDesignation(Request $request, Designation $designation): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $designation->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access to designation outside your organization.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => $designation,
        ]);
    }

    public function updateDesignation(Request $request, Designation $designation): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $designation->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to update designation outside your organization.'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:128',
            'code' => 'nullable|string|max:64',
            'level' => 'nullable|integer|min:1|max:10',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $designation->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Designation updated successfully.',
            'data' => $designation,
        ]);
    }

    public function destroyDesignation(Request $request, Designation $designation): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $designation->organization_id)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized to delete designation outside your organization.'], 403);
        }

        if ($designation->employees()->whereNull('deleted_at')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete designation with active employees assigned. Reassign employees first.',
            ], 422);
        }

        $designation->delete();

        return response()->json([
            'success' => true,
            'message' => 'Designation deleted successfully.',
        ]);
    }
}
