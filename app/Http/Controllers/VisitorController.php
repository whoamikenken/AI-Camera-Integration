<?php

namespace App\Http\Controllers;

use App\Http\Requests\CancelVisitRequest;
use App\Http\Requests\CheckInVisitRequest;
use App\Http\Requests\CreateVisitRequest;
use App\Http\Requests\ExpressCheckInRequest;
use App\Http\Requests\StoreVisitorRequest;
use App\Http\Requests\UpdateVisitorRequest;
use App\Models\AccessLog;
use App\Models\Employee;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\DataErasureService;
use App\Services\VisitorSyncService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class VisitorController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(
        protected VisitorSyncService $visitorSyncService
    ) {}

    // =========================================================================
    // Visitor Profiles
    // =========================================================================

    /**
     * Apply SARGable case-insensitive prefix search (ILIKE on PostgreSQL, LIKE on SQLite)
     * across visitor profile columns without wrapping columns in LOWER(COALESCE(...)).
     */
    protected function applyVisitorSearchPredicates($query, string $search, array $columns): void
    {
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $prefix = "{$search}%";

        $query->where(function ($q) use ($columns, $likeOp, $prefix, $search) {
            foreach ($columns as $idx => $col) {
                if ($idx === 0) {
                    $q->where($col, $likeOp, $prefix);
                } else {
                    $q->orWhere($col, $likeOp, $prefix);
                }
            }

            if (str_contains($search, ' ') && in_array('first_name', $columns, true) && in_array('last_name', $columns, true)) {
                [$firstPart, $restPart] = preg_split('/\s+/', $search, 2);
                if ($firstPart !== '' && $restPart !== '') {
                    $q->orWhere(function ($nameQ) use ($likeOp, $firstPart, $restPart) {
                        $nameQ->where('first_name', $likeOp, "{$firstPart}%")
                            ->where('last_name', $likeOp, "{$restPart}%");
                    });
                }
            }
        });
    }

    public function index(Request $request): JsonResponse
    {
        $query = Visitor::with(['organization', 'latestVisit'])->withCount('visits');
        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            if ($search !== '') {
                $this->applyVisitorSearchPredicates($query, $search, [
                    'first_name', 'last_name', 'phone', 'company', 'id_number', 'email',
                ]);
            }
        }

        if ($request->filled('is_blocked')) {
            $query->where('is_blocked', filter_var($request->query('is_blocked'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) $request->query('per_page', 20);
        return response()->json($query->orderBy('first_name')->paginate($perPage));
    }

    /**
     * Fast returning-visitor search by name, phone, company, or email.
     */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) ($request->query('q') ?? $request->query('search') ?? ''));
        $query = Visitor::with(['latestVisit'])->withCount('visits');
        $this->scopeQueryToTenantOrGlobal($query, $request);

        if ($term !== '') {
            $this->applyVisitorSearchPredicates($query, $term, [
                'first_name', 'last_name', 'phone', 'company', 'email',
            ]);
        }

        $visitors = $query->orderByDesc('updated_at')->limit(15)->get();

        return response()->json([
            'data' => $visitors,
        ]);
    }

    public function store(StoreVisitorRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = $request->user();
        if ($user && ! $user->hasRole('super-admin') && $user->organization_id) {
            if (! empty($validated['organization_id']) && (int) $validated['organization_id'] !== (int) $user->organization_id) {
                return response()->json([
                    'message' => 'Unauthorized to create a visitor for another organization.',
                ], 403);
            }
            $validated['organization_id'] = (int) $user->organization_id;
        } elseif (empty($validated['organization_id'])) {
            $tenantOrgId = $this->resolveTenantOrganizationId($request);
            if ($tenantOrgId !== null) {
                $validated['organization_id'] = $tenantOrgId;
            }
        }

        if (empty($validated['first_name']) && !empty($validated['full_name'])) {
            $parts = preg_split('/\s+/', trim((string) $validated['full_name']), 2);
            $validated['first_name'] = $parts[0] ?: 'Visitor';
            $validated['last_name'] = $validated['last_name'] ?? ($parts[1] ?? '');
        }

        $photoBase64 = $validated['photo_base64'] ?? null;
        $photoUrl = $validated['photo_url'] ?? null;
        $snapId = !empty($validated['source_stranger_snap_id']) ? (int) $validated['source_stranger_snap_id'] : null;

        unset($validated['full_name'], $validated['photo'], $validated['photo_base64'], $validated['photo_url']);

        $visitor = Visitor::create($validated);

        if ($request->hasFile('photo') || !empty($photoBase64) || !empty($photoUrl) || $snapId) {
            $visitor = $this->visitorSyncService->attachFace(
                $visitor,
                $request->file('photo'),
                $photoBase64,
                $photoUrl,
                $snapId
            );
        }

        return response()->json([
            'message' => 'Visitor profile created successfully.',
            'data' => $visitor,
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $visitor = Visitor::with([
            'visits.host',
            'visits.personnel:id,customize_id,name,person_type,photo_path',
            'visits.latestAccessLog.device',
            'sourceStrangerSnap',
        ])->withCount(['visits', 'accessLogs'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visitor outside your organization.',
            ], 403);
        }

        return response()->json(['data' => $visitor]);
    }

    /**
     * Full visitor biometric profile, visit log history, and linked camera access scans.
     */
    public function history(Request $request, int $id): JsonResponse
    {
        $visitor = Visitor::with([
            'sourceStrangerSnap',
            'visits' => fn ($q) => $q->with(['host', 'latestAccessLog.device'])->withCount('accessLogs')->orderByDesc('id'),
        ])->withCount(['visits', 'accessLogs'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visitor history outside your organization.',
            ], 403);
        }

        $accessLogs = AccessLog::with(['device', 'visit'])
            ->where('visitor_id', $visitor->id)
            ->orderByDesc('captured_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => [
                'visitor' => $visitor,
                'visits' => $visitor->visits,
                'access_logs' => $accessLogs,
            ],
        ]);
    }

    public function update(UpdateVisitorRequest $request, int $id): JsonResponse
    {
        $visitor = Visitor::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visitor outside your organization.',
            ], 403);
        }

        $validated = $request->validated();

        if (!empty($validated['full_name']) && empty($validated['first_name'])) {
            $parts = preg_split('/\s+/', trim((string) $validated['full_name']), 2);
            $validated['first_name'] = $parts[0] ?: $visitor->first_name;
            $validated['last_name'] = $parts[1] ?? '';
        }

        $photoBase64 = $validated['photo_base64'] ?? null;
        $photoUrl = $validated['photo_url'] ?? null;
        $snapId = !empty($validated['source_stranger_snap_id']) ? (int) $validated['source_stranger_snap_id'] : null;

        unset($validated['full_name'], $validated['photo'], $validated['photo_base64'], $validated['photo_url']);

        $visitor->update($validated);

        if ($request->hasFile('photo') || !empty($photoBase64) || !empty($photoUrl) || $snapId) {
            $visitor = $this->visitorSyncService->attachFace(
                $visitor,
                $request->file('photo'),
                $photoBase64,
                $photoUrl,
                $snapId
            );
        }

        return response()->json([
            'message' => 'Visitor profile updated successfully.',
            'data' => $visitor,
        ]);
    }

    public function block(Request $request, int $id): JsonResponse
    {
        $visitor = Visitor::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visitor outside your organization.',
            ], 403);
        }

        $validated = $request->validate([
            'is_blocked' => 'required|boolean',
            'block_reason' => 'nullable|string|max:500',
        ]);

        $visitor->update($validated);

        if ($visitor->is_blocked) {
            $activeVisits = Visit::where('visitor_id', $visitor->id)
                ->whereIn('status', ['checked_in', 'overstayed'])
                ->get();

            foreach ($activeVisits as $activeVisit) {
                $this->visitorSyncService->revokeVisitorFace($activeVisit);
                $activeVisit->update([
                    'status' => 'cancelled',
                    'cancellation_reason' => 'Visitor added to security watchlist',
                    'cancelled_by' => $request->user()?->id,
                    'cancelled_at' => now(),
                ]);
                \App\Events\VisitorSyncUpdated::dispatch($activeVisit->fresh(['visitor']));
            }

            VisitorSyncService::invalidateStatsCache();

            $vName = trim("{$visitor->first_name} {$visitor->last_name}") ?: "Visitor #{$visitor->id}";
            \App\Services\NotificationService::notifyRoles(
                ['super-admin', 'admin', 'security', 'receptionist'],
                'Visitor Added to Watchlist',
                "{$vName} was flagged on the security watchlist." . (!empty($validated['block_reason']) ? " Reason: {$validated['block_reason']}" : ''),
                'critical',
                'visitor',
                '#visitors',
                ['visitor_id' => $visitor->id]
            );
        }

        return response()->json([
            'message' => $visitor->is_blocked ? 'Visitor added to security watchlist.' : 'Visitor removed from security watchlist.',
            'data' => $visitor,
        ]);
    }

    public function eraseBiometrics(
        Request $request,
        int $id,
        DataErasureService $erasureService
    ): JsonResponse {
        $visitor = Visitor::findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to erase biometric data outside your organization.',
            ], 403);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $result = $erasureService->eraseVisitorBiometrics(
            $visitor,
            $validated['reason'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Visitor biometric data and PII erased successfully.',
            'data' => $result,
        ]);
    }

    // =========================================================================
    // Visits Lifecycle
    // =========================================================================

    public function listVisits(Request $request): JsonResponse
    {
        // Perf Task 8.4: Constrain personnel columns (excluding photo_base64) and replace correlated withCount('accessLogs')
        $query = Visit::with([
            'visitor',
            'host',
            'personnel:id,customize_id,name,person_type,photo_path',
            'latestAccessLog.device',
        ]);

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->whereHas('visitor', function ($vq) use ($tenantOrgId) {
                $vq->where('organization_id', $tenantOrgId)
                    ->orWhereNull('organization_id');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('sync_status')) {
            $query->where('sync_status', $request->query('sync_status'));
        }

        if ($request->filled('visitor_id')) {
            $query->where('visitor_id', $request->query('visitor_id'));
        }

        if ($request->filled('host_employee_id')) {
            $query->where('host_employee_id', $request->query('host_employee_id'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            if ($search !== '') {
                $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $prefix = "{$search}%";

                // Perf Task 8.5: SARGable prefix ILIKE/LIKE predicates (backed by pg_trgm GIN indexes on PostgreSQL)
                $query->where(function ($q) use ($likeOp, $prefix, $search) {
                    $q->where('badge_number', $likeOp, $prefix)
                      ->orWhere('purpose', $likeOp, $prefix)
                      ->orWhereHas('visitor', function ($vq) use ($search) {
                          $this->applyVisitorSearchPredicates($vq, $search, [
                              'first_name', 'last_name', 'phone', 'company',
                          ]);
                      });
                });
            }
        }

        if ($request->filled('date')) {
            try {
                $date = Carbon::parse($request->query('date'));
                $startOfDay = $date->copy()->startOfDay();
                $endOfDay = $date->copy()->endOfDay();
                $query->whereBetween('expected_arrival', [$startOfDay, $endOfDay]);
            } catch (\Throwable) {
                $query->whereRaw('1 = 0');
            }
        }

        $perPage = (int) $request->query('per_page', 20);
        $paginated = $query->orderByDesc('id')->paginate($perPage);

        // Perf Task 8.4: Batched & cached GROUP BY visit_id counts instead of correlated COUNT(*) subquery
        $visitIds = $paginated->getCollection()->pluck('id')->all();
        $countsByVisitId = [];
        if (!empty($visitIds)) {
            $sortedIds = $visitIds;
            sort($sortedIds);
            $version = (int) Cache::get('visitor_stats:version', 1);
            $countCacheKey = "visit_access_log_counts:v{$version}:" . md5(implode(',', $sortedIds));

            $countsByVisitId = Cache::remember($countCacheKey, 15, function () use ($sortedIds) {
                return AccessLog::query()
                    ->whereIn('visit_id', $sortedIds)
                    ->selectRaw('visit_id, COUNT(*) as cnt')
                    ->groupBy('visit_id')
                    ->pluck('cnt', 'visit_id')
                    ->map(fn ($cnt) => (int) $cnt)
                    ->all();
            });
        }

        $paginated->getCollection()->each(function (Visit $visit) use ($countsByVisitId) {
            $visit->setAttribute('access_logs_count', (int) ($countsByVisitId[$visit->id] ?? 0));
        });

        $stats = $this->calculateVisitorStats($request);
        $response = $paginated->toArray();
        $response['stats'] = $stats;
        $response['meta'] = [
            'stats' => $stats,
        ];

        return response()->json($response);
    }

    /**
     * Get facility-wide aggregate visitor statistics.
     */
    public function stats(Request $request): JsonResponse
    {
        $stats = $this->calculateVisitorStats($request);

        return response()->json([
            'data' => $stats,
            'stats' => $stats,
            'meta' => [
                'stats' => $stats,
            ],
        ]);
    }

    /**
     * Calculate facility-wide visitor aggregate statistics via single conditional aggregation + 15s cache.
     */
    protected function calculateVisitorStats(Request $request): array
    {
        $today = Carbon::today();
        $isDateFiltered = $request->filled('date');

        if ($isDateFiltered) {
            try {
                $targetDate = Carbon::parse($request->query('date'));
                $startOfDay = $targetDate->copy()->startOfDay();
                $endOfDay = $targetDate->copy()->endOfDay();
                $dateKey = $targetDate->toDateString();
            } catch (\Throwable) {
                return [
                    'expected_today' => 0,
                    'checked_in' => 0,
                    'checked_out' => 0,
                    'overdue' => 0,
                    'no_show' => 0,
                    'total' => 0,
                ];
            }
        } else {
            $startOfDay = $today->copy()->startOfDay();
            $endOfDay = $today->copy()->endOfDay();
            $dateKey = 'all:' . $today->toDateString();
        }

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        $orgScopeKey = $tenantOrgId !== null ? "org:{$tenantOrgId}" : 'org:all';
        $version = (int) Cache::get('visitor_stats:version', 1);
        $cacheKey = "visitor_stats:{$orgScopeKey}:{$dateKey}:v{$version}";

        return Cache::remember($cacheKey, 15, function () use ($startOfDay, $endOfDay, $tenantOrgId) {
            $startStr = $startOfDay->format('Y-m-d H:i:s');
            $endStr = $endOfDay->format('Y-m-d H:i:s');
            $nowStr = Carbon::now()->format('Y-m-d H:i:s');

            $statsQuery = Visit::query();
            if ($tenantOrgId !== null) {
                $statsQuery->whereHas('visitor', function ($vq) use ($tenantOrgId) {
                    $vq->where('organization_id', $tenantOrgId)
                        ->orWhereNull('organization_id');
                });
            }

            $row = $statsQuery->selectRaw("
                COUNT(CASE WHEN status = 'expected' AND expected_arrival BETWEEN ? AND ? THEN 1 END) as expected_today,
                COUNT(CASE WHEN status = 'checked_in' THEN 1 END) as checked_in,
                COUNT(CASE WHEN status = 'checked_out' AND (check_out_time BETWEEN ? AND ? OR (check_out_time IS NULL AND updated_at BETWEEN ? AND ?)) THEN 1 END) as checked_out,
                COUNT(CASE WHEN status = 'overstayed' OR (status = 'checked_in' AND ((expires_at IS NOT NULL AND expires_at < ?) OR (expires_at IS NULL AND expected_departure IS NOT NULL AND expected_departure < ?))) THEN 1 END) as overdue,
                COUNT(CASE WHEN status = 'no_show' AND (expected_arrival BETWEEN ? AND ? OR updated_at BETWEEN ? AND ?) THEN 1 END) as no_show,
                COUNT(CASE WHEN expected_arrival BETWEEN ? AND ? THEN 1 END) as total
            ", [
                $startStr, $endStr,
                $startStr, $endStr, $startStr, $endStr,
                $nowStr, $nowStr,
                $startStr, $endStr, $startStr, $endStr,
                $startStr, $endStr,
            ])->first();

            return [
                'expected_today' => (int) ($row->expected_today ?? 0),
                'checked_in' => (int) ($row->checked_in ?? 0),
                'checked_out' => (int) ($row->checked_out ?? 0),
                'overdue' => (int) ($row->overdue ?? 0),
                'no_show' => (int) ($row->no_show ?? 0),
                'total' => (int) ($row->total ?? 0),
            ];
        });
    }

    public function preRegister(CreateVisitRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $visitor = Visitor::find($validated['visitor_id']);
        if (!$visitor) {
            return response()->json([
                'message' => 'Visitor not found.',
            ], 404);
        }

        if (! $this->canAccessTenantOrg($request, $visitor->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visitor outside your organization.',
            ], 403);
        }

        if ($visitor->is_blocked) {
            return response()->json([
                'message' => 'Visitor is on security watchlist and cannot be scheduled.',
            ], 403);
        }

        $hostId = $validated['host_employee_id'] ?? null;
        if ($hostId) {
            $host = Employee::findOrFail($hostId);
            $hostId = $host->id;
        }

        $visit = Visit::create([
            'visitor_id' => $visitor->id,
            'host_employee_id' => $hostId,
            'purpose' => $validated['purpose'] ?? 'meeting',
            'purpose_detail' => $validated['purpose_detail'] ?? null,
            'expected_arrival' => $validated['expected_arrival'] ?? now(),
            'status' => 'expected',
        ]);

        VisitorSyncService::invalidateStatsCache();
        $visit->load(['visitor', 'host']);

        if ($visit->host?->user_id) {
            $vName = trim("{$visitor->first_name} {$visitor->last_name}") ?: "Visitor #{$visitor->id}";
            $eta = $visit->expected_arrival ? $visit->expected_arrival->format('M j, H:i') : 'today';
            \App\Services\NotificationService::notifyUser(
                (int) $visit->host->user_id,
                'Visitor Pre-Registered',
                "{$vName} has been pre-registered to visit you ({$eta}).",
                'info',
                'visitor',
                '#visitors',
                ['visit_id' => $visit->id, 'visitor_id' => $visitor->id]
            );
        }

        return response()->json([
            'message' => 'Visit pre-registered successfully.',
            'data' => $visit,
        ], 201);
    }

    /**
     * Atomic Express Desk check-in (returning visitor or new visitor + face + immediate camera whitelist sync).
     */
    public function expressCheckIn(ExpressCheckInRequest $request): JsonResponse
    {
        try {
            $visit = $this->visitorSyncService->expressCheckIn(
                $request->validated(),
                $request->file('photo')
            );

            return response()->json([
                'message' => 'Visitor checked in successfully. Temporary camera whitelist sync queued.',
                'data' => $visit,
            ], 201);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function checkIn(CheckInVisitRequest $request, int $id): JsonResponse
    {
        $visit = Visit::with('visitor')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visit->visitor?->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visit outside your organization.',
            ], 403);
        }

        $validated = $request->validated();

        try {
            if ($visit->visitor && ($request->hasFile('photo') || !empty($validated['photo_base64']) || !empty($validated['photo_url']) || !empty($validated['source_stranger_snap_id']))) {
                $this->visitorSyncService->attachFace(
                    $visit->visitor,
                    $request->file('photo'),
                    $validated['photo_base64'] ?? null,
                    $validated['photo_url'] ?? null,
                    !empty($validated['source_stranger_snap_id']) ? (int) $validated['source_stranger_snap_id'] : null
                );
                $visit->refresh();
            }

            $checkedIn = $this->visitorSyncService->checkIn($visit, $validated);

            $vName = trim(($visit->visitor?->first_name ?? '') . ' ' . ($visit->visitor?->last_name ?? '')) ?: "Visitor";
            \App\Services\NotificationService::notifyRoles(
                ['super-admin', 'admin', 'security', 'receptionist'],
                'Visitor Checked In',
                "{$vName} checked in and biometric access is provisioning.",
                'info',
                'visitor',
                '#visitors',
                ['visit_id' => $visit->id, 'visitor_id' => $visit->visitor_id]
            );

            return response()->json([
                'message' => 'Visitor checked in successfully. Biometric access provisioned.',
                'data' => $checkedIn,
            ]);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    /**
     * Retry a failed/pending camera sync task for a visit.
     */
    public function retrySync(Request $request, int $id): JsonResponse
    {
        $visit = Visit::with(['visitor', 'personnel'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visit->visitor?->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visit outside your organization.',
            ], 403);
        }

        try {
            $updated = $this->visitorSyncService->retrySync($visit);

            return response()->json([
                'message' => 'Camera whitelist sync re-queued via Sync Outbox.',
                'data' => $updated,
            ]);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function checkOut(Request $request, int $id): JsonResponse
    {
        $visit = Visit::with('visitor')->find($id);
        if (!$visit) {
            return response()->json([
                'message' => 'Visit not found.',
            ], 404);
        }

        if (! $this->canAccessTenantOrg($request, $visit->visitor?->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visit outside your organization.',
            ], 403);
        }

        if (!in_array($visit->status, ['checked_in', 'overstayed'], true)) {
            return response()->json([
                'message' => "Cannot check out visit with status '{$visit->status}'.",
            ], 422);
        }

        $checkedOut = $this->visitorSyncService->checkOut($visit);

        return response()->json([
            'message' => 'Visitor checked out successfully. Biometric access revoked.',
            'data' => $checkedOut,
        ]);
    }

    public function showVisit(Request $request, int $id): JsonResponse
    {
        $visit = Visit::with(['visitor', 'host', 'personnel:id,customize_id,name,person_type,photo_path'])->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visit->visitor?->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visit outside your organization.',
            ], 403);
        }

        return response()->json(['data' => $visit]);
    }

    public function cancel(CancelVisitRequest $request, int $id): JsonResponse
    {
        $visit = Visit::with('visitor')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $visit->visitor?->organization_id, true)) {
            return response()->json([
                'message' => 'Unauthorized access to visit outside your organization.',
            ], 403);
        }

        $validated = $request->validated();

        try {
            $rawReason = $validated['reason'] ?? $request->input('cancellation_reason');
            $reason = !empty(trim((string) $rawReason)) ? trim((string) $rawReason) : 'Cancelled by user';
            $cancelledVisit = $this->visitorSyncService->cancelVisit(
                $visit,
                $request->user(),
                $reason
            );

            return response()->json([
                'message' => 'Visit cancelled successfully. Biometric access revoked.',
                'data' => $cancelledVisit,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function cancelVisit(CancelVisitRequest $request, int $id): JsonResponse
    {
        return $this->cancel($request, $id);
    }

    public function overstayed(Request $request): JsonResponse
    {
        $query = Visit::with(['visitor', 'host.department', 'personnel:id,customize_id,name,person_type,photo_path', 'latestAccessLog.device']);

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        if ($tenantOrgId !== null) {
            $query->whereHas('visitor', function ($vq) use ($tenantOrgId) {
                $vq->where('organization_id', $tenantOrgId)
                    ->orWhereNull('organization_id');
            });
        }

        $query->where(function ($q) {
                $q->where('status', 'overstayed')
                  ->orWhere(function ($sub) {
                      $sub->where('status', 'checked_in')
                          ->where(function ($timeQ) {
                              $timeQ->where(function ($exp) {
                                  $exp->whereNotNull('expires_at')
                                      ->where('expires_at', '<=', now());
                              })->orWhere(function ($dep) {
                                  $dep->whereNull('expires_at')
                                      ->whereNotNull('expected_departure')
                                      ->where('expected_departure', '<=', now()->subMinutes(15));
                              });
                          });
                  });
            })
            ->orderByRaw('COALESCE(expires_at, expected_departure) ASC');

        $perPage = (int) $request->query('per_page', 20);
        return response()->json($query->paginate($perPage));
    }
}
