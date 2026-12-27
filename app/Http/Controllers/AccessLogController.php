<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccessLogController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = AccessLog::with(['device', 'personnel:id,customize_id,name,person_type,photo_path']);
        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->input('device_id'));
        }

        if ($request->filled('verify_status')) {
            $query->where('verify_status', (int) $request->input('verify_status'));
        }

        if ($request->filled('person_type')) {
            $query->where('person_type', (int) $request->input('person_type'));
        }

        if ($request->filled('min_similarity')) {
            $query->where('similarity', '>=', (float) $request->input('min_similarity'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('person_name', $like, "{$search}%")
                  ->orWhere('device_id', $like, "{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('customize_id', (int) $search);
                }
            });
        }

        if ($request->filled('from')) {
            $query->where('captured_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->where('captured_at', '<=', $request->input('to'));
        }

        $perPage = $request->filled('per_page') ? (int) $request->input('per_page') : 20;
        $logs = $query->orderBy('captured_at', 'desc')->paginate($perPage);

        return response()->json($logs);
    }

    public function show(Request $request, AccessLog $accessLog): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $accessLog->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to access log outside your organization.',
            ], 403);
        }

        return response()->json($accessLog->load(['device', 'personnel:id,customize_id,name,person_type,photo_path']));
    }
}
