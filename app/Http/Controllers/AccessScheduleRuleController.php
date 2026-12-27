<?php

namespace App\Http\Controllers;

use App\Models\AccessScheduleRule;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccessScheduleRuleController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = AccessScheduleRule::query()
            ->with(['organization:id,name,code']);

        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($request->filled('search')) {
            $search = $request->query('search');
            $like = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('name', $like, "%{$search}%");
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $query->orderBy('name');

        if ($request->boolean('all')) {
            return response()->json([
                'success' => true,
                'data' => $query->get(),
            ]);
        }

        return response()->json($query->paginate((int) $request->input('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => 'nullable|integer|exists:organizations,id',
            'name' => 'required|string|max:128',
            'days_of_week' => 'required|array|min:1',
            'days_of_week.*' => 'integer|between:0,7',
            'start_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'end_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'timezone' => 'nullable|string|timezone:all|max:64',
            'is_active' => 'nullable|boolean',
        ]);

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to create access schedule rules in another organization.',
                ], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        }

        $validated['days_of_week'] = $this->normalizeDays($validated['days_of_week']);
        $validated['timezone'] = $validated['timezone'] ?? 'UTC';
        $validated['is_active'] = $validated['is_active'] ?? true;

        $rule = AccessScheduleRule::create($validated);
        $rule->load(['organization:id,name,code']);

        return response()->json([
            'success' => true,
            'message' => 'Access schedule rule created successfully.',
            'data' => $rule,
            'id' => $rule->id,
        ], 201);
    }

    public function show(Request $request, AccessScheduleRule $accessScheduleRule): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $accessScheduleRule->organization_id, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to schedule rule outside your organization.',
            ], 403);
        }

        $accessScheduleRule->load(['organization:id,name,code']);

        return response()->json([
            'success' => true,
            'data' => $accessScheduleRule,
            'id' => $accessScheduleRule->id,
        ]);
    }

    public function update(Request $request, AccessScheduleRule $accessScheduleRule): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $accessScheduleRule->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to update schedule rule outside your organization.',
            ], 403);
        }

        $validated = $request->validate([
            'organization_id' => 'nullable|integer|exists:organizations,id',
            'name' => 'sometimes|required|string|max:128',
            'days_of_week' => 'sometimes|required|array|min:1',
            'days_of_week.*' => 'integer|between:0,7',
            'start_time' => ['sometimes', 'required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'end_time' => ['sometimes', 'required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
            'timezone' => 'sometimes|nullable|string|timezone:all|max:64',
            'is_active' => 'sometimes|boolean',
        ]);

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (array_key_exists('organization_id', $validated) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized to move schedule rule to another organization.',
                ], 403);
            }
            unset($validated['organization_id']);
        }

        if (isset($validated['days_of_week'])) {
            $validated['days_of_week'] = $this->normalizeDays($validated['days_of_week']);
        }
        if (array_key_exists('timezone', $validated) && empty($validated['timezone'])) {
            $validated['timezone'] = 'UTC';
        }

        $accessScheduleRule->update($validated);
        $accessScheduleRule->load(['organization:id,name,code']);

        return response()->json([
            'success' => true,
            'message' => 'Access schedule rule updated successfully.',
            'data' => $accessScheduleRule,
        ]);
    }

    public function destroy(Request $request, AccessScheduleRule $accessScheduleRule): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $accessScheduleRule->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete schedule rule outside your organization.',
            ], 403);
        }

        $accessScheduleRule->delete();

        return response()->json([
            'success' => true,
            'message' => 'Access schedule rule deleted successfully.',
        ]);
    }

    /**
     * Normalize day integers to unique sorted ISO-8601 values (1..7, mapping 0 -> 7).
     *
     * @param array<int, int|string> $days
     * @return array<int, int>
     */
    protected function normalizeDays(array $days): array
    {
        $result = [];
        foreach ($days as $day) {
            $intDay = (int) $day;
            if ($intDay === 0) {
                $intDay = 7;
            }
            if ($intDay >= 1 && $intDay <= 7) {
                $result[$intDay] = $intDay;
            }
        }
        ksort($result);

        return array_values($result);
    }
}
