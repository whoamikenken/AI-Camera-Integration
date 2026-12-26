<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Setting;
use App\Services\SettingService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    use ResolvesTenantOrganization;

    /**
     * Resolve effective organization_id for settings/audit actions.
     * Non-super-admin users with an organization_id cannot read/mutate global (null) or foreign org settings.
     *
     * @return array{0: int|null, 1: JsonResponse|null}
     */
    private function resolveSettingsOrgContext(Request $request, bool $isMutation = false): array
    {
        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if ($request->exists('organization_id')) {
                $raw = $request->input('organization_id');
                if ($raw === null || $raw === '' || (int) $raw !== (int) $user->organization_id) {
                    return [null, response()->json([
                        'success' => false,
                        'message' => $isMutation
                            ? 'Unauthorized to modify global or another organization\'s settings.'
                            : 'Unauthorized access to settings outside your organization.',
                    ], 403)];
                }
            }

            return [(int) $user->organization_id, null];
        }

        $orgId = $this->resolveTenantOrganizationId($request);

        return [$orgId, null];
    }

    /**
     * List all settings grouped by category.
     */
    public function index(Request $request): JsonResponse
    {
        [$orgId, $errorResponse] = $this->resolveSettingsOrgContext($request, false);
        if ($errorResponse) {
            return $errorResponse;
        }

        $grouped = SettingService::getAllGrouped($orgId);

        return response()->json([
            'success' => true,
            'data' => $grouped,
        ]);
    }

    /**
     * Public branding and general configuration (unauthenticated).
     */
    public function publicSettings(): JsonResponse
    {
        $data = Cache::remember('settings.public', 3600, function () {
            $publicSettings = Setting::whereNull('organization_id')
                ->where('is_public', true)
                ->get();

            $data = [];
            foreach ($publicSettings as $setting) {
                $data[$setting->key] = $setting->casted_value;
            }

            return $data;
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Bulk update settings (accepts key-value map or array of setting objects).
     */
    public function update(Request $request): JsonResponse
    {
        [$orgId, $errorResponse] = $this->resolveSettingsOrgContext($request, true);
        if ($errorResponse) {
            return $errorResponse;
        }

        $payload = $request->all();
        $settingsData = $payload['settings'] ?? $payload;

        $updated = [];

        if (is_array($settingsData)) {
            // Check if sequential array of objects: [['key' => ..., 'value' => ...], ...]
            if (isset($settingsData[0]) && is_array($settingsData[0])) {
                foreach ($settingsData as $item) {
                    if (isset($item['key'])) {
                        $key = $item['key'];
                        $val = $item['value'] ?? null;
                        $type = $item['type'] ?? null;
                        $desc = $item['description'] ?? null;
                        $setting = SettingService::set($key, $val, $orgId, $type, $desc);
                        $updated[$key] = $setting->casted_value;
                    }
                }
            } else {
                // Associative map: ['key' => 'val', ...]
                foreach ($settingsData as $key => $val) {
                    if ($key === 'organization_id') {
                        continue;
                    }
                    $setting = SettingService::set($key, $val, $orgId);
                    $updated[$key] = $setting->casted_value;
                }
            }
        }

        Cache::forget('settings.public');

        return response()->json([
            'success' => true,
            'message' => 'Settings updated successfully.',
            'data' => $updated,
        ]);
    }

    /**
     * Reset settings to global defaults.
     */
    public function reset(Request $request): JsonResponse
    {
        [$orgId, $errorResponse] = $this->resolveSettingsOrgContext($request, true);
        if ($errorResponse) {
            return $errorResponse;
        }
        $group = $request->input('group');

        SettingService::reset($group, $orgId);

        return response()->json([
            'success' => true,
            'message' => 'Settings reset successfully.',
        ]);
    }

    /**
     * List filterable, paginated audit logs.
     */
    public function auditLogs(Request $request): JsonResponse
    {
        [$orgId, $errorResponse] = $this->resolveSettingsOrgContext($request, false);
        if ($errorResponse) {
            return $errorResponse;
        }

        $query = AuditLog::with(['user:id,name,email', 'organization:id,name,code'])
            ->orderByDesc('created_at');

        if ($orgId !== null) {
            $query->where('organization_id', $orgId);
        }

        if ($request->has('action') && $request->action) {
            $query->where('action', $request->action);
        }

        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        if ($request->has('auditable_type') && $request->auditable_type) {
            $raw = (string) $request->auditable_type;
            $type = str_contains($raw, '\\') ? $raw : "App\\Models\\{$raw}";
            $query->where(function ($q) use ($raw, $type, $like) {
                $q->where('auditable_type', $like, "%{$raw}%")
                    ->orWhere('auditable_type', $type);
            });
        }

        if ($request->has('user_id') && $request->user_id) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->has('start_date') && $request->start_date) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->has('search') && $request->search) {
            $term = $request->search;
            $query->where(function ($q) use ($term, $like) {
                $q->where('description', $like, "%{$term}%")
                    ->orWhere('auditable_id', $like, "%{$term}%")
                    ->orWhere('ip_address', $like, "%{$term}%");
            });
        }

        if (! $request->boolean('include_heartbeats')) {
            $driver = DB::getDriverName();
            $query->where(function ($q) use ($driver) {
                $q->whereNull('auditable_type')
                    ->orWhere('action', '!=', 'update')
                    ->orWhereNotIn('auditable_type', [Device::class, 'Device'])
                    ->orWhereNull('new_values')
                    ->orWhereNot(function ($hb) use ($driver) {
                        if ($driver === 'pgsql') {
                            $hb->whereRaw("jsonb_typeof(new_values::jsonb) = 'object'")
                                ->whereRaw("(new_values::jsonb -> 'last_heartbeat_at') IS NOT NULL")
                                ->whereRaw("(new_values::jsonb - 'last_heartbeat_at' - 'updated_at') = '{}'::jsonb");
                        } elseif ($driver === 'sqlite') {
                            $hb->whereRaw('json_valid(new_values)')
                                ->whereRaw("json_type(new_values) = 'object'")
                                ->whereRaw("json_type(new_values, '$.last_heartbeat_at') IS NOT NULL")
                                ->whereRaw("json_remove(new_values, '$.last_heartbeat_at', '$.updated_at') = '{}'");
                        } else {
                            $hb->whereRaw("JSON_CONTAINS_PATH(new_values, 'one', '$.last_heartbeat_at')")
                                ->whereRaw("JSON_LENGTH(JSON_REMOVE(new_values, '$.last_heartbeat_at', '$.updated_at')) = 0");
                        }
                    });
            });
        }

        $perPage = min((int) $request->input('per_page', 25), 100);
        $logs = $query->paginate($perPage);

        return response()->json($logs);
    }

    /**
     * Show single audit log entry.
     */
    public function showAuditLog(Request $request, AuditLog $auditLog): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $auditLog->organization_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized access to audit log outside your organization.',
            ], 403);
        }

        $auditLog->load(['user', 'organization']);

        return response()->json([
            'success' => true,
            'data' => $auditLog,
        ]);
    }
}
