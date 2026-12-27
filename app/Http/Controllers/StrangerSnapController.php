<?php

namespace App\Http\Controllers;

use App\Models\StrangerSnap;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StrangerSnapController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = StrangerSnap::with('device');
        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($deviceId = $request->input('device_id')) {
            $query->where('device_id', $deviceId);
        }

        if ($from = $request->input('from')) {
            $query->where('captured_at', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->where('captured_at', '<=', $to);
        }

        $snaps = $query->orderBy('captured_at', 'desc')->paginate($request->input('per_page', 20));

        return response()->json($snaps);
    }

    public function show(Request $request, StrangerSnap $strangerSnap): JsonResponse
    {
        if (! $this->canAccessTenantOrg($request, $strangerSnap->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to stranger snap outside your organization.',
            ], 403);
        }

        return response()->json($strangerSnap->load('device'));
    }
}
