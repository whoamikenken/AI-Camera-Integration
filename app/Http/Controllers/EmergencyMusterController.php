<?php

namespace App\Http\Controllers;

use App\Models\EmergencyEvent;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MusterCheckin;
use App\Models\Visitor;
use App\Services\MusterRosterService;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class EmergencyMusterController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(private readonly MusterRosterService $musterService)
    {
    }

    /**
     * GET /api/emergency/muster-roster
     * Return live on-premises headcount, active emergency event (if any), recent events, and locations.
     */
    public function roster(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'event_id' => ['nullable', 'integer', 'exists:emergency_events,id'],
            'subject_type' => ['nullable', 'string', Rule::in(MusterCheckin::SUBJECT_TYPES)],
            'status' => ['nullable', 'string', Rule::in(MusterCheckin::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        if ($locationId !== null) {
            $location = Location::find($locationId);
            if (! $location || ! $this->canAccessTenantOrg($request, $location->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Location belongs to another organization.',
                ], 403);
            }
        }

        $event = null;
        if (! empty($validated['event_id'])) {
            $event = EmergencyEvent::with(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name'])
                ->find((int) $validated['event_id']);
            if (! $event || ! $this->canAccessTenantOrg($request, $event->organization_id, allowGlobalNull: true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Emergency event belongs to another organization.',
                ], 403);
            }
        } else {
            $activeQuery = EmergencyEvent::query()
                ->with(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name'])
                ->active()
                ->orderByDesc('triggered_at');

            $this->scopeQueryToTenant($activeQuery, $request);

            if ($locationId !== null) {
                $activeQuery->where(function ($q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereNull('location_id');
                });
            }

            $event = $activeQuery->first();
        }

        $rosterData = $this->musterService->buildRoster(
            organizationId: $tenantOrgId,
            locationId: $locationId,
            event: $event,
            filters: [
                'subject_type' => $validated['subject_type'] ?? null,
                'status' => $validated['status'] ?? null,
                'search' => $validated['search'] ?? null,
            ],
        );

        $recentEventsQuery = EmergencyEvent::query()
            ->with(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name'])
            ->orderByDesc('triggered_at')
            ->limit(10);
        $this->scopeQueryToTenant($recentEventsQuery, $request);

        $locationsQuery = Location::query()
            ->select(['id', 'organization_id', 'name', 'code', 'is_active'])
            ->where('is_active', true)
            ->orderBy('name');
        $this->scopeQueryToTenant($locationsQuery, $request);

        return response()->json([
            'success' => true,
            'data' => array_merge($rosterData, [
                'recent_events' => $recentEventsQuery->get()
                    ->map(fn (EmergencyEvent $e) => $this->musterService->serializeEvent($e))
                    ->values()
                    ->all(),
                'locations' => $locationsQuery->get(),
            ]),
        ]);
    }

    /**
     * GET /api/emergency/muster-roster/export
     * Export the live/event muster roster as CSV or PDF.
     */
    public function export(Request $request): Response|JsonResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', 'string', Rule::in(['csv', 'pdf'])],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'event_id' => ['nullable', 'integer', 'exists:emergency_events,id'],
            'subject_type' => ['nullable', 'string', Rule::in(MusterCheckin::SUBJECT_TYPES)],
            'status' => ['nullable', 'string', Rule::in(MusterCheckin::STATUSES)],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $format = strtolower((string) ($validated['format'] ?? 'csv'));
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        if ($locationId !== null) {
            $location = Location::find($locationId);
            if (! $location || ! $this->canAccessTenantOrg($request, $location->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Location belongs to another organization.',
                ], 403);
            }
        }

        $event = null;
        if (! empty($validated['event_id'])) {
            $event = EmergencyEvent::find((int) $validated['event_id']);
            if (! $event || ! $this->canAccessTenantOrg($request, $event->organization_id, allowGlobalNull: true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Emergency event belongs to another organization.',
                ], 403);
            }
        } else {
            $activeQuery = EmergencyEvent::query()->active()->orderByDesc('triggered_at');
            $this->scopeQueryToTenant($activeQuery, $request);
            if ($locationId !== null) {
                $activeQuery->where(fn ($q) => $q->where('location_id', $locationId)->orWhereNull('location_id'));
            }
            $event = $activeQuery->first();
        }

        $rosterData = $this->musterService->buildRoster(
            organizationId: $tenantOrgId,
            locationId: $locationId,
            event: $event,
            filters: [
                'subject_type' => $validated['subject_type'] ?? null,
                'status' => $validated['status'] ?? null,
                'search' => $validated['search'] ?? null,
            ],
        );

        $timestamp = now()->format('Ymd-His');

        if ($format === 'pdf') {
            $binary = $this->musterService->exportPdf($rosterData);

            return response($binary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"muster-roster-{$timestamp}.pdf\"",
                'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            ]);
        }

        $csv = $this->musterService->exportCsv($rosterData);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"muster-roster-{$timestamp}.csv\"",
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * POST /api/emergency/events
     * Trigger a new emergency / facility lockdown event.
     */
    public function trigger(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(EmergencyEvent::TYPES)],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $request->user();
        $tenantOrgId = $this->resolveTenantOrganizationId($request);
        $locationId = isset($validated['location_id']) ? (int) $validated['location_id'] : null;

        if ($locationId !== null) {
            $location = Location::find($locationId);
            if (! $location || ! $this->canAccessTenantOrg($request, $location->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Location belongs to another organization.',
                ], 403);
            }
            $tenantOrgId = $tenantOrgId ?? $location->organization_id;
        }

        $result = $this->musterService->triggerEvent(
            user: $user,
            organizationId: $tenantOrgId,
            locationId: $locationId,
            type: $validated['type'],
            notes: $validated['notes'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Emergency event triggered and muster alerts dispatched.',
            'data' => [
                'event' => $this->musterService->serializeEvent($result['event']),
                'summary' => $result['summary'],
            ],
        ], 201);
    }

    /**
     * PUT /api/emergency/events/{id}/resolve
     * Resolve an active emergency event and issue all-clear.
     */
    public function resolve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $event = EmergencyEvent::find($id);
        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'Emergency event not found.',
            ], 404);
        }

        if (! $this->canAccessTenantOrg($request, $event->organization_id, allowGlobalNull: true)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Emergency event belongs to another organization.',
            ], 403);
        }

        if ($event->status === EmergencyEvent::STATUS_RESOLVED) {
            return response()->json([
                'success' => false,
                'message' => 'Emergency event is already resolved.',
            ], 422);
        }

        $result = $this->musterService->resolveEvent($event, $request->user(), $validated['notes'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Emergency event resolved.',
            'data' => [
                'event' => $this->musterService->serializeEvent($result['event']),
                'summary' => $result['summary'],
            ],
        ]);
    }

    /**
     * PATCH /api/emergency/events/{id}/muster/{subjectId}
     * Tap-to-account muster check-off for an employee or visitor during an active emergency.
     */
    public function checkin(Request $request, int $id, int $subjectId): JsonResponse
    {
        $validated = $request->validate([
            'subject_type' => ['required', 'string', Rule::in(MusterCheckin::SUBJECT_TYPES)],
            'status' => ['required', 'string', Rule::in(MusterCheckin::STATUSES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $event = EmergencyEvent::find($id);
        if (! $event) {
            return response()->json([
                'success' => false,
                'message' => 'Emergency event not found.',
            ], 404);
        }

        if (! $this->canAccessTenantOrg($request, $event->organization_id, allowGlobalNull: true)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Emergency event belongs to another organization.',
            ], 403);
        }

        if ($event->status !== EmergencyEvent::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot update muster check-ins on a resolved emergency event.',
            ], 422);
        }

        // Verify subject exists and belongs to the same tenant organization
        if ($validated['subject_type'] === MusterCheckin::SUBJECT_EMPLOYEE) {
            $employee = Employee::find($subjectId);
            if (! $employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found.',
                ], 404);
            }
            if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Employee belongs to another organization.',
                ], 403);
            }
        } else {
            $visitor = Visitor::find($subjectId);
            if (! $visitor) {
                return response()->json([
                    'success' => false,
                    'message' => 'Visitor not found.',
                ], 404);
            }
            if (! $this->canAccessTenantOrg($request, $visitor->organization_id, allowGlobalNull: true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Visitor belongs to another organization.',
                ], 403);
            }
        }

        $result = $this->musterService->recordCheckin(
            event: $event,
            subjectType: $validated['subject_type'],
            subjectId: $subjectId,
            status: $validated['status'],
            user: $request->user(),
            notes: $validated['notes'] ?? null,
        );

        $checkin = $result['checkin'];

        return response()->json([
            'success' => true,
            'message' => 'Muster status updated.',
            'data' => [
                'checkin' => [
                    'id' => $checkin->id,
                    'emergency_event_id' => $checkin->emergency_event_id,
                    'subject_type' => $checkin->subject_type,
                    'subject_id' => $checkin->subject_id,
                    'status' => $checkin->status,
                    'accounted_by' => $checkin->accountedBy?->name,
                    'accounted_at' => $checkin->accounted_at?->toISOString(),
                    'notes' => $checkin->notes,
                ],
                'summary' => $result['summary'],
            ],
        ]);
    }
}
