<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccessLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AccessLog::with(['device', 'personnel:id,customize_id,name,person_type,photo_path']);

        if ($deviceId = $request->input('device_id')) {
            $query->where('device_id', $deviceId);
        }

        if ($request->has('verify_status') && $request->input('verify_status') !== '') {
            $query->where('verify_status', (int) $request->input('verify_status'));
        }

        if ($request->has('person_type') && $request->input('person_type') !== '') {
            $query->where('person_type', (int) $request->input('person_type'));
        }

        if ($minSim = $request->input('min_similarity')) {
            $query->where('similarity', '>=', (float) $minSim);
        }

        if ($search = trim((string) $request->input('search'))) {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like) {
                $q->where('person_name', $like, "{$search}%")
                  ->orWhere('device_id', $like, "{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('customize_id', (int) $search);
                }
            });
        }

        if ($from = $request->input('from')) {
            $query->where('captured_at', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->where('captured_at', '<=', $to);
        }

        $logs = $query->orderBy('captured_at', 'desc')->paginate($request->input('per_page', 20));

        return response()->json($logs);
    }

    public function show(AccessLog $accessLog): JsonResponse
    {
        return response()->json($accessLog->load(['device', 'personnel:id,customize_id,name,person_type,photo_path']));
    }
}
