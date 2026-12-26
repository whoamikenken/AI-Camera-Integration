<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBotSubscription;
use App\Services\AuditService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class UserController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = User::with([
            'roles:id,name,slug',
            'organization:id,name,code',
            'employee:id,user_id,employee_code,first_name,last_name,department_id',
        ]);

        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('phone', $like, "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $roleFilter = trim((string) $request->query('role'));
            $query->whereHas('roles', function ($q) use ($roleFilter) {
                if (ctype_digit($roleFilter)) {
                    $q->where('roles.id', (int) $roleFilter);
                } else {
                    $q->where('roles.slug', $roleFilter);
                }
            });
        }

        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        return response()->json($query->orderBy('name')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $authUser = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'phone' => 'nullable|string|max:32',
            'organization_id' => 'nullable|exists:organizations,id',
            'is_active' => 'nullable|boolean',
            'roles' => 'nullable|array',
            'roles.*' => 'nullable',
            'employee_id' => 'nullable|exists:employees,id',
        ]);

        $orgId = $validated['organization_id'] ?? $authUser?->organization_id;
        if ($authUser && ! $authUser->hasRole('super-admin') && $authUser->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $authUser->organization_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create users in another organization.',
                ], 403);
            }
            $orgId = (int) $authUser->organization_id;
        }

        $requestedRoles = $validated['roles'] ?? [];
        if ($authUser && ! $authUser->hasRole('super-admin')) {
            $resolvedSlugs = $this->resolveRoleSlugs($requestedRoles);
            if (in_array('super-admin', $resolvedSlugs, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only a Super Administrator can assign the super-admin role.',
                ], 403);
            }
        }

        if (! empty($validated['employee_id']) && $orgId) {
            $empCheck = Employee::find($validated['employee_id']);
            if ($empCheck && $empCheck->organization_id && (int) $empCheck->organization_id !== (int) $orgId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee belongs to a different organization.',
                ], 422);
            }
        }

        $user = DB::transaction(function () use ($validated, $orgId, $requestedRoles) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'organization_id' => $orgId,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (! empty($requestedRoles)) {
                $user->syncRoles($requestedRoles);
            }

            if (! empty($validated['employee_id'])) {
                Employee::where('id', (int) $validated['employee_id'])
                    ->update(['user_id' => $user->id]);
            }

            return $user;
        });

        $user->load(['roles:id,name,slug', 'organization:id,name,code', 'employee:id,user_id,employee_code,first_name,last_name']);
        AuditService::log(
            'user.created',
            $user,
            "Created user {$user->email}",
            null,
            ['email' => $user->email, 'roles' => $user->roles->pluck('slug')->all()],
            $user->organization_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User created successfully.',
            'data' => $user,
        ], 201);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $user->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to user outside your organization.',
            ], 403);
        }

        $user->load(['roles:id,name,slug', 'organization:id,name,code', 'employee:id,user_id,employee_code,first_name,last_name']);

        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if (! $this->canAccessTenantOrg($request, $user->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to user outside your organization.',
            ], 403);
        }

        if ($authUser && ! $authUser->hasRole('super-admin') && $user->hasRole('super-admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Only a Super Administrator can modify a Super Administrator account.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|email|max:255|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8',
            'phone' => 'nullable|string|max:32',
            'organization_id' => 'nullable|exists:organizations,id',
            'is_active' => 'nullable|boolean',
            'roles' => 'nullable|array',
            'roles.*' => 'nullable',
            'employee_id' => 'nullable|exists:employees,id',
        ]);

        if ($authUser && (int) $authUser->id === (int) $user->id) {
            if (array_key_exists('is_active', $validated) && ! $validated['is_active']) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot deactivate your own account.',
                ], 422);
            }

            if (array_key_exists('roles', $validated) && $user->hasRole('super-admin')) {
                $targetSlugs = $this->resolveRoleSlugs($validated['roles'] ?? []);
                if (! in_array('super-admin', $targetSlugs, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You cannot remove your own super-admin role.',
                    ], 422);
                }
            }
        }

        if ($authUser && ! $authUser->hasRole('super-admin')) {
            if (array_key_exists('organization_id', $validated) && $authUser->organization_id && (int) $validated['organization_id'] !== (int) $authUser->organization_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to move user to another organization.',
                ], 403);
            }

            if (array_key_exists('roles', $validated)) {
                $targetSlugs = $this->resolveRoleSlugs($validated['roles'] ?? []);
                if (in_array('super-admin', $targetSlugs, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Only a Super Administrator can assign the super-admin role.',
                    ], 403);
                }
            }
        }

        if (! empty($validated['employee_id'])) {
            $empCheck = Employee::find((int) $validated['employee_id']);
            if ($empCheck && ! $this->canAccessTenantOrg($request, $empCheck->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to link an employee from another organization.',
                ], 403);
            }
            $effectiveOrgId = array_key_exists('organization_id', $validated)
                ? $validated['organization_id']
                : $user->organization_id;
            if ($empCheck && $effectiveOrgId && $empCheck->organization_id && (int) $empCheck->organization_id !== (int) $effectiveOrgId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee belongs to a different organization.',
                ], 422);
            }
        }

        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'roles' => $user->roles->pluck('slug')->all(),
        ];

        DB::transaction(function () use ($user, $validated) {
            $updates = [];
            if (array_key_exists('name', $validated)) {
                $updates['name'] = $validated['name'];
            }
            if (array_key_exists('email', $validated)) {
                $updates['email'] = $validated['email'];
            }
            if (array_key_exists('phone', $validated)) {
                $updates['phone'] = $validated['phone'];
            }
            if (array_key_exists('organization_id', $validated)) {
                $updates['organization_id'] = $validated['organization_id'];
            }
            if (array_key_exists('is_active', $validated)) {
                $updates['is_active'] = (bool) $validated['is_active'];
            }
            if (! empty($validated['password'])) {
                $updates['password'] = Hash::make($validated['password']);
            }

            if (! empty($updates)) {
                $user->update($updates);
            }

            if (array_key_exists('roles', $validated)) {
                $user->syncRoles($validated['roles'] ?? []);
            }

            if (array_key_exists('employee_id', $validated)) {
                $newEmpId = $validated['employee_id'] ? (int) $validated['employee_id'] : null;
                Employee::where('user_id', $user->id)
                    ->when($newEmpId, fn ($q) => $q->where('id', '!=', $newEmpId))
                    ->update(['user_id' => null]);

                if ($newEmpId) {
                    Employee::where('id', $newEmpId)->update(['user_id' => $user->id]);
                }
            }

            if (! $user->is_active) {
                $user->tokens()->delete();
                if (Schema::hasTable('user_bot_subscriptions')) {
                    $user->botSubscriptions()
                        ->where('status', UserBotSubscription::STATUS_ACTIVE)
                        ->update([
                            'status' => UserBotSubscription::STATUS_REVOKED,
                            'revoked_reason' => UserBotSubscription::REVOKED_USER_INACTIVE,
                        ]);
                }
            }
        });

        $user->refresh()->load(['roles:id,name,slug', 'organization:id,name,code', 'employee:id,user_id,employee_code,first_name,last_name']);

        AuditService::log(
            'user.updated',
            $user,
            "Updated user {$user->email}",
            $oldValues,
            [
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => (bool) $user->is_active,
                'roles' => $user->roles->pluck('slug')->all(),
            ],
            $user->organization_id
        );

        return response()->json([
            'success' => true,
            'message' => 'User updated successfully.',
            'data' => $user,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if (! $this->canAccessTenantOrg($request, $user->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to user outside your organization.',
            ], 403);
        }

        if ($authUser && (int) $authUser->id === (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot delete your own user account.',
            ], 422);
        }

        if ($authUser && ! $authUser->hasRole('super-admin') && $user->hasRole('super-admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Only a Super Administrator can delete a Super Administrator account.',
            ], 403);
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();

            if (Schema::hasTable('user_bot_subscriptions')) {
                $user->botSubscriptions()
                    ->where('status', UserBotSubscription::STATUS_ACTIVE)
                    ->update([
                        'status' => UserBotSubscription::STATUS_REVOKED,
                        'revoked_reason' => UserBotSubscription::REVOKED_ADMIN_REVOKED,
                    ]);
            }

            Employee::where('user_id', $user->id)->update(['user_id' => null]);

            AuditService::log(
                'user.deleted',
                $user,
                "Deleted user {$user->email}",
                ['email' => $user->email],
                null,
                $user->organization_id
            );

            $user->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'User deleted successfully.',
        ]);
    }

    /**
     * @param  array<int, mixed>  $roles
     * @return array<int, string>
     */
    private function resolveRoleSlugs(array $roles): array
    {
        $slugs = [];
        $ids = [];

        foreach ($roles as $role) {
            if ($role instanceof Role) {
                $slugs[] = $role->slug;
            } elseif (is_int($role) || (is_string($role) && ctype_digit($role))) {
                $ids[] = (int) $role;
            } elseif (is_string($role) && trim($role) !== '') {
                $slugs[] = trim($role);
            }
        }

        if (! empty($ids)) {
            $slugs = array_merge($slugs, Role::whereIn('id', $ids)->pluck('slug')->all());
        }

        return array_values(array_unique($slugs));
    }
}
