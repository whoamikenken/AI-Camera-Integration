<?php

namespace App\Services;

use App\Events\EmergencyAlertBroadcasted;
use App\Models\AttendancePunch;
use App\Models\EmergencyEvent;
use App\Models\Employee;
use App\Models\Location;
use App\Models\MusterCheckin;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;

class MusterRosterService
{
    public const ON_PREMISES_LOOKBACK_HOURS = 24;

    /**
     * Build the live on-premises muster roster and summary for an organization/location/event.
     *
     * @param  array{subject_type?: ?string, status?: ?string, search?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function buildRoster(
        ?int $organizationId = null,
        ?int $locationId = null,
        ?EmergencyEvent $event = null,
        array $filters = [],
    ): array {
        $effectiveLocationId = $locationId ?? $event?->location_id;

        $checkinsByKey = collect();
        if ($event !== null) {
            $checkinsByKey = MusterCheckin::query()
                ->with('accountedBy:id,name')
                ->where('emergency_event_id', $event->id)
                ->get()
                ->keyBy(static fn (MusterCheckin $c): string => "{$c->subject_type}:{$c->subject_id}");
        }

        $items = [];

        // 1. Live on-premises employees from directional AttendancePunch records
        foreach ($this->resolveOnPremisesEmployees($organizationId, $effectiveLocationId) as $empItem) {
            $items[$empItem['subject_key']] = $empItem;
        }

        // 2. Live on-premises visitors from active Visit records (status = 'checked_in')
        foreach ($this->resolveOnPremisesVisitors($organizationId, $effectiveLocationId) as $visItem) {
            $items[$visItem['subject_key']] = $visItem;
        }

        // 3. Merge existing MusterCheckin records for the active/selected event so snapshotted subjects never vanish
        if ($event !== null && $checkinsByKey->isNotEmpty()) {
            $missingEmployeeIds = [];
            $missingVisitorIds = [];

            foreach ($checkinsByKey as $key => $checkin) {
                if (! isset($items[$key])) {
                    if ($checkin->subject_type === MusterCheckin::SUBJECT_EMPLOYEE) {
                        $missingEmployeeIds[] = (int) $checkin->subject_id;
                    } elseif ($checkin->subject_type === MusterCheckin::SUBJECT_VISITOR) {
                        $missingVisitorIds[] = (int) $checkin->subject_id;
                    }
                }
            }

            if (! empty($missingEmployeeIds)) {
                $employees = Employee::query()
                    ->with(['department:id,name', 'location:id,name'])
                    ->whereIn('id', $missingEmployeeIds)
                    ->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))
                    ->get();

                foreach ($employees as $employee) {
                    $key = MusterCheckin::SUBJECT_EMPLOYEE . ':' . $employee->id;
                    $items[$key] = [
                        'subject_key' => $key,
                        'subject_type' => MusterCheckin::SUBJECT_EMPLOYEE,
                        'subject_id' => (int) $employee->id,
                        'visit_id' => null,
                        'name' => $employee->name,
                        'code_or_badge' => $employee->employee_code ?: "EMP-{$employee->id}",
                        'department_or_company' => $employee->department?->name ?? 'Unassigned',
                        'host_name' => null,
                        'phone' => $employee->phone,
                        'emergency_contact_name' => $employee->emergency_contact_name,
                        'emergency_contact_phone' => $employee->emergency_contact_phone,
                        'location_id' => $employee->location_id ? (int) $employee->location_id : null,
                        'location_name' => $employee->location?->name ?? 'Unassigned',
                        'last_seen_at' => null,
                        'last_device_name' => null,
                        'muster_status' => MusterCheckin::STATUS_UNACCOUNTED,
                        'accounted_at' => null,
                        'accounted_by' => null,
                        'notes' => null,
                    ];
                }
            }

            if (! empty($missingVisitorIds)) {
                $visitors = Visitor::query()
                    ->whereIn('id', $missingVisitorIds)
                    ->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))
                    ->get();

                foreach ($visitors as $visitor) {
                    $key = MusterCheckin::SUBJECT_VISITOR . ':' . $visitor->id;
                    $items[$key] = [
                        'subject_key' => $key,
                        'subject_type' => MusterCheckin::SUBJECT_VISITOR,
                        'subject_id' => (int) $visitor->id,
                        'visit_id' => null,
                        'name' => $visitor->name,
                        'code_or_badge' => "VIS-{$visitor->id}",
                        'department_or_company' => $visitor->company ?: 'Visitor',
                        'host_name' => null,
                        'phone' => $visitor->phone,
                        'emergency_contact_name' => null,
                        'emergency_contact_phone' => null,
                        'location_id' => $effectiveLocationId,
                        'location_name' => $event->location?->name ?? 'Unassigned',
                        'last_seen_at' => null,
                        'last_device_name' => null,
                        'muster_status' => MusterCheckin::STATUS_UNACCOUNTED,
                        'accounted_at' => null,
                        'accounted_by' => null,
                        'notes' => null,
                    ];
                }
            }
        }

        // Apply muster_checkins status overlay
        foreach ($items as $key => &$item) {
            /** @var MusterCheckin|null $checkin */
            $checkin = $checkinsByKey->get($key);
            if ($checkin) {
                $item['muster_status'] = $checkin->status;
                $item['accounted_at'] = $checkin->accounted_at?->toISOString();
                $item['accounted_by'] = $checkin->accountedBy?->name;
                $item['notes'] = $checkin->notes;
            }
        }
        unset($item);

        $allItems = array_values($items);
        $summary = $this->computeSummary($allItems);

        // Apply optional view filters (subject_type, status, search)
        $filtered = $this->applyFilters($allItems, $filters);

        // Sort: missing -> unaccounted -> exempt -> accounted, then name ASC
        $statusPriority = [
            MusterCheckin::STATUS_MISSING => 0,
            MusterCheckin::STATUS_UNACCOUNTED => 1,
            MusterCheckin::STATUS_EXEMPT => 2,
            MusterCheckin::STATUS_ACCOUNTED => 3,
        ];

        usort($filtered, static function (array $a, array $b) use ($statusPriority): int {
            $pa = $statusPriority[$a['muster_status']] ?? 9;
            $pb = $statusPriority[$b['muster_status']] ?? 9;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        $locationName = 'All Locations';
        if ($effectiveLocationId !== null) {
            $locationName = Location::query()->whereKey($effectiveLocationId)->value('name') ?? "Location #{$effectiveLocationId}";
        }

        return [
            'location_id' => $effectiveLocationId,
            'location_name' => $locationName,
            'active_event' => $event ? $this->serializeEvent($event) : null,
            'summary' => $summary,
            'roster' => $filtered,
            'generated_at' => now()->toISOString(),
        ];
    }

    /**
     * Trigger a new emergency event, snapshot on-premises roster into muster_checkins,
     * broadcast via Reverb, and fan out critical alerts to verified admin bots.
     *
     * @return array{event: EmergencyEvent, summary: array<string, mixed>}
     */
    public function triggerEvent(
        User $user,
        ?int $organizationId,
        ?int $locationId,
        string $type,
        ?string $notes = null,
    ): array {
        $event = DB::transaction(function () use ($user, $organizationId, $locationId, $type, $notes): EmergencyEvent {
            $event = EmergencyEvent::create([
                'organization_id' => $organizationId,
                'location_id' => $locationId,
                'triggered_by' => $user->id,
                'type' => $type,
                'status' => EmergencyEvent::STATUS_ACTIVE,
                'notes' => $notes,
                'triggered_at' => now(),
            ]);

            $liveRoster = $this->buildRoster($organizationId, $locationId, null);
            $now = now();
            $rows = [];

            foreach ($liveRoster['roster'] as $item) {
                $rows[] = [
                    'emergency_event_id' => $event->id,
                    'subject_type' => $item['subject_type'],
                    'subject_id' => $item['subject_id'],
                    'status' => MusterCheckin::STATUS_UNACCOUNTED,
                    'accounted_by' => null,
                    'accounted_at' => null,
                    'notes' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($rows)) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    MusterCheckin::insert($chunk);
                }
            }

            return $event->load(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name']);
        });

        $rosterData = $this->buildRoster($organizationId, $locationId, $event);
        $summary = $rosterData['summary'];

        try {
            event(new EmergencyAlertBroadcasted($event, 'triggered', $summary));
        } catch (\Throwable $e) {
            Log::warning("MusterRosterService: Broadcast skipped on trigger for event #{$event->id}: {$e->getMessage()}");
        }

        $locationLabel = $event->location?->name ?? 'All Locations';
        $typeLabel = strtoupper($event->type);
        $headcount = (int) ($summary['total_on_premises'] ?? 0);

        $alertTitle = "EMERGENCY {$typeLabel}: {$locationLabel}";
        $alertMessage = "Emergency {$event->type} triggered by {$user->name} for {$locationLabel}. "
            . "Live on-premises headcount: {$headcount} ({$summary['employees_count']} employees, {$summary['visitors_count']} visitors). "
            . ($notes ? "Notes: {$notes}" : 'Begin muster roll call immediately.');

        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'security'],
            $alertTitle,
            $alertMessage,
            'critical',
            'security',
            '#muster',
            [
                'emergency_event_id' => $event->id,
                'type' => $event->type,
                'location_id' => $event->location_id,
                'location_name' => $locationLabel,
                'total_on_premises' => $headcount,
                'triggered_by' => $user->name,
            ]
        );

        return [
            'event' => $event,
            'summary' => $summary,
        ];
    }

    /**
     * Resolve an active emergency event and broadcast the all-clear.
     *
     * @return array{event: EmergencyEvent, summary: array<string, mixed>}
     */
    public function resolveEvent(EmergencyEvent $event, User $user, ?string $notes = null): array
    {
        $combinedNotes = $event->notes;
        if ($notes !== null && trim($notes) !== '') {
            $combinedNotes = $combinedNotes
                ? trim($combinedNotes) . "\n[Resolved] " . trim($notes)
                : '[Resolved] ' . trim($notes);
        }

        $event->update([
            'status' => EmergencyEvent::STATUS_RESOLVED,
            'resolved_at' => now(),
            'resolved_by' => $user->id,
            'notes' => $combinedNotes,
        ]);

        $event->load(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name']);
        $rosterData = $this->buildRoster($event->organization_id, $event->location_id, $event);
        $summary = $rosterData['summary'];

        try {
            event(new EmergencyAlertBroadcasted($event, 'resolved', $summary));
        } catch (\Throwable $e) {
            Log::warning("MusterRosterService: Broadcast skipped on resolve for event #{$event->id}: {$e->getMessage()}");
        }

        $locationLabel = $event->location?->name ?? 'All Locations';
        NotificationService::notifyRoles(
            ['super-admin', 'admin', 'security'],
            "ALL CLEAR: {$locationLabel}",
            "Emergency {$event->type} (#{$event->id}) resolved by {$user->name}. "
                . "Final tally: {$summary['accounted_count']}/{$summary['total_on_premises']} accounted, "
                . "{$summary['unaccounted_count']} unaccounted, {$summary['missing_count']} missing.",
            'info',
            'security',
            '#muster',
            [
                'emergency_event_id' => $event->id,
                'status' => EmergencyEvent::STATUS_RESOLVED,
                'location_id' => $event->location_id,
                'resolved_by' => $user->name,
            ]
        );

        return [
            'event' => $event,
            'summary' => $summary,
        ];
    }

    /**
     * Record or update a muster check-in for a subject in an emergency event.
     *
     * @return array{checkin: MusterCheckin, summary: array<string, mixed>}
     */
    public function recordCheckin(
        EmergencyEvent $event,
        string $subjectType,
        int $subjectId,
        string $status,
        User $user,
        ?string $notes = null,
    ): array {
        $isAccounted = $status === MusterCheckin::STATUS_ACCOUNTED;

        $checkin = MusterCheckin::updateOrCreate(
            [
                'emergency_event_id' => $event->id,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
            ],
            [
                'status' => $status,
                'accounted_by' => $isAccounted ? $user->id : ($status === MusterCheckin::STATUS_UNACCOUNTED ? null : $user->id),
                'accounted_at' => $isAccounted ? now() : null,
                'notes' => $notes,
            ]
        );

        $checkin->load('accountedBy:id,name');

        $rosterData = $this->buildRoster($event->organization_id, $event->location_id, $event);
        $summary = $rosterData['summary'];

        try {
            event(new EmergencyAlertBroadcasted($event, 'checkin_updated', $summary, $checkin));
        } catch (\Throwable $e) {
            Log::warning("MusterRosterService: Broadcast skipped on checkin update for event #{$event->id}: {$e->getMessage()}");
        }

        return [
            'checkin' => $checkin,
            'summary' => $summary,
        ];
    }

    /**
     * Export roster data as RFC 4180 CSV with formula injection protection.
     *
     * @param  array<string, mixed>  $rosterData
     */
    public function exportCsv(array $rosterData): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, [
            'Type',
            'Name',
            'ID / Badge',
            'Department / Company',
            'Location',
            'Last Seen',
            'Last Device',
            'Muster Status',
            'Accounted By',
            'Accounted At',
            'Phone',
            'Emergency Contact',
            'Emergency Phone',
            'Notes',
        ]);

        foreach ($rosterData['roster'] ?? [] as $row) {
            fputcsv($handle, [
                $this->sanitizeCsvCell(strtoupper((string) ($row['subject_type'] ?? ''))),
                $this->sanitizeCsvCell((string) ($row['name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['code_or_badge'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['department_or_company'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['location_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['last_seen_at'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['last_device_name'] ?? '')),
                $this->sanitizeCsvCell(strtoupper((string) ($row['muster_status'] ?? 'unaccounted'))),
                $this->sanitizeCsvCell((string) ($row['accounted_by'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['accounted_at'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['phone'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['emergency_contact_name'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['emergency_contact_phone'] ?? '')),
                $this->sanitizeCsvCell((string) ($row['notes'] ?? '')),
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv !== false ? $csv : '';
    }

    /**
     * Export roster data as PDF binary via barryvdh/laravel-dompdf.
     *
     * @param  array<string, mixed>  $rosterData
     */
    public function exportPdf(array $rosterData): string
    {
        $html = View::make('emergency.muster-roster-pdf', ['rosterData' => $rosterData])->render();

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'landscape');

            return $pdf->output();
        }

        throw new \RuntimeException('PDF export engine (barryvdh/laravel-dompdf) is not available.');
    }

    /**
     * Serialize an EmergencyEvent model for API responses.
     *
     * @return array<string, mixed>
     */
    public function serializeEvent(EmergencyEvent $event): array
    {
        $event->loadMissing(['location:id,name', 'triggeredBy:id,name', 'resolvedBy:id,name']);

        return [
            'id' => $event->id,
            'organization_id' => $event->organization_id,
            'location_id' => $event->location_id,
            'location_name' => $event->location?->name ?? 'All Locations',
            'type' => $event->type,
            'status' => $event->status,
            'notes' => $event->notes,
            'triggered_by' => $event->triggered_by,
            'triggered_by_name' => $event->triggeredBy?->name,
            'triggered_at' => $event->triggered_at?->toISOString(),
            'resolved_by' => $event->resolved_by,
            'resolved_by_name' => $event->resolvedBy?->name,
            'resolved_at' => $event->resolved_at?->toISOString(),
        ];
    }

    /**
     * Resolve employees currently on-premises using directional AttendancePunch records.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveOnPremisesEmployees(?int $organizationId, ?int $locationId): array
    {
        $cutoff = Carbon::now()->subHours(self::ON_PREMISES_LOOKBACK_HOURS);

        $punches = AttendancePunch::query()
            ->with([
                'employee:id,organization_id,department_id,location_id,employee_code,first_name,last_name,phone,emergency_contact_name,emergency_contact_phone',
                'employee.department:id,name',
                'employee.location:id,name',
                'device:id,device_id,name,location_id,device_role',
                'device.location:id,name',
            ])
            ->where('punch_time', '>=', $cutoff)
            ->whereHas('employee', function ($q) use ($organizationId) {
                if ($organizationId !== null) {
                    $q->where('organization_id', $organizationId);
                }
            })
            ->orderByDesc('punch_time')
            ->orderByDesc('id')
            ->get();

        $grouped = $punches->groupBy('employee_id');
        $result = [];

        foreach ($grouped as $employeePunches) {
            /** @var AttendancePunch $latest */
            $latest = $employeePunches->first();
            $employee = $latest->employee;
            if (! $employee) {
                continue;
            }

            $direction = strtolower(trim((string) $latest->direction));
            $isOnPremises = match ($direction) {
                'in' => true,
                'out' => false,
                default => ($employeePunches->count() % 2) === 1,
            };

            if (! $isOnPremises) {
                continue;
            }

            $resolvedLocationId = $latest->device?->location_id ?? $employee->location_id;
            $resolvedLocationName = $latest->device?->location?->name ?? $employee->location?->name ?? 'Unassigned';

            if ($locationId !== null && (int) $resolvedLocationId !== $locationId) {
                continue;
            }

            $key = MusterCheckin::SUBJECT_EMPLOYEE . ':' . $employee->id;
            $result[] = [
                'subject_key' => $key,
                'subject_type' => MusterCheckin::SUBJECT_EMPLOYEE,
                'subject_id' => (int) $employee->id,
                'visit_id' => null,
                'name' => $employee->name,
                'code_or_badge' => $employee->employee_code ?: "EMP-{$employee->id}",
                'department_or_company' => $employee->department?->name ?? 'Unassigned',
                'host_name' => null,
                'phone' => $employee->phone,
                'emergency_contact_name' => $employee->emergency_contact_name,
                'emergency_contact_phone' => $employee->emergency_contact_phone,
                'location_id' => $resolvedLocationId ? (int) $resolvedLocationId : null,
                'location_name' => $resolvedLocationName,
                'last_seen_at' => $latest->punch_time?->toISOString(),
                'last_device_name' => $latest->device?->name ?? $latest->device_id,
                'muster_status' => MusterCheckin::STATUS_UNACCOUNTED,
                'accounted_at' => null,
                'accounted_by' => null,
                'notes' => null,
            ];
        }

        return $result;
    }

    /**
     * Resolve active checked-in visitors currently on-premises.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveOnPremisesVisitors(?int $organizationId, ?int $locationId): array
    {
        $visits = Visit::query()
            ->with([
                'visitor:id,organization_id,first_name,last_name,company,phone',
                'host:id,organization_id,location_id,first_name,last_name,phone',
                'host.location:id,name',
                'device:id,device_id,organization_id,name,location_id',
                'device.location:id,name',
            ])
            ->where('status', 'checked_in')
            ->whereNull('check_out_time')
            ->when($organizationId !== null, function ($q) use ($organizationId) {
                $q->where(function ($sub) use ($organizationId) {
                    $sub->whereHas('visitor', fn ($vq) => $vq->where('organization_id', $organizationId))
                        ->orWhere(function ($fallback) use ($organizationId) {
                            $fallback->whereHas('visitor', fn ($vq) => $vq->whereNull('organization_id'))
                                ->where(function ($orgCheck) use ($organizationId) {
                                    $orgCheck->whereHas('host', fn ($hq) => $hq->where('organization_id', $organizationId))
                                        ->orWhereHas('device', fn ($dq) => $dq->where('organization_id', $organizationId));
                                });
                        });
                });
            })
            ->orderByDesc('check_in_time')
            ->orderByDesc('id')
            ->get();

        $seenVisitorIds = [];
        $result = [];

        foreach ($visits as $visit) {
            $visitor = $visit->visitor;
            if (! $visitor || isset($seenVisitorIds[$visitor->id])) {
                continue;
            }

            $resolvedLocationId = $visit->device?->location_id ?? $visit->host?->location_id;
            $resolvedLocationName = $visit->device?->location?->name ?? $visit->host?->location?->name ?? 'Unassigned';

            if ($locationId !== null && (int) $resolvedLocationId !== $locationId) {
                continue;
            }

            $seenVisitorIds[$visitor->id] = true;
            $key = MusterCheckin::SUBJECT_VISITOR . ':' . $visitor->id;

            $result[] = [
                'subject_key' => $key,
                'subject_type' => MusterCheckin::SUBJECT_VISITOR,
                'subject_id' => (int) $visitor->id,
                'visit_id' => (int) $visit->id,
                'name' => $visitor->name,
                'code_or_badge' => $visit->badge_number ?: "VIS-{$visit->id}",
                'department_or_company' => $visitor->company ?: 'Visitor',
                'host_name' => $visit->host?->name,
                'phone' => $visitor->phone,
                'emergency_contact_name' => $visit->host?->name,
                'emergency_contact_phone' => $visit->host?->phone,
                'location_id' => $resolvedLocationId ? (int) $resolvedLocationId : null,
                'location_name' => $resolvedLocationName,
                'last_seen_at' => $visit->check_in_time?->toISOString(),
                'last_device_name' => $visit->device?->name ?? $visit->device_id,
                'muster_status' => MusterCheckin::STATUS_UNACCOUNTED,
                'accounted_at' => null,
                'accounted_by' => null,
                'notes' => null,
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, int|float>
     */
    private function computeSummary(array $items): array
    {
        $total = count($items);
        $employees = 0;
        $visitors = 0;
        $accounted = 0;
        $unaccounted = 0;
        $missing = 0;
        $exempt = 0;

        foreach ($items as $item) {
            if ($item['subject_type'] === MusterCheckin::SUBJECT_EMPLOYEE) {
                $employees++;
            } else {
                $visitors++;
            }

            match ($item['muster_status']) {
                MusterCheckin::STATUS_ACCOUNTED => $accounted++,
                MusterCheckin::STATUS_MISSING => $missing++,
                MusterCheckin::STATUS_EXEMPT => $exempt++,
                default => $unaccounted++,
            };
        }

        $accountable = max(0, $total - $exempt);
        $completionPct = $accountable > 0
            ? round(($accounted / $accountable) * 100, 1)
            : 100.0;

        return [
            'total_on_premises' => $total,
            'employees_count' => $employees,
            'visitors_count' => $visitors,
            'accounted_count' => $accounted,
            'unaccounted_count' => $unaccounted,
            'missing_count' => $missing,
            'exempt_count' => $exempt,
            'completion_percentage' => $completionPct,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array{subject_type?: ?string, status?: ?string, search?: ?string}  $filters
     * @return list<array<string, mixed>>
     */
    private function applyFilters(array $items, array $filters): array
    {
        $subjectType = isset($filters['subject_type']) && $filters['subject_type'] !== ''
            ? strtolower(trim((string) $filters['subject_type']))
            : null;
        $status = isset($filters['status']) && $filters['status'] !== ''
            ? strtolower(trim((string) $filters['status']))
            : null;
        $search = isset($filters['search']) && $filters['search'] !== ''
            ? mb_strtolower(trim((string) $filters['search']))
            : null;

        return array_values(array_filter($items, static function (array $item) use ($subjectType, $status, $search): bool {
            if ($subjectType !== null && $item['subject_type'] !== $subjectType) {
                return false;
            }
            if ($status !== null && $item['muster_status'] !== $status) {
                return false;
            }
            if ($search !== null) {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $item['name'] ?? '',
                    $item['code_or_badge'] ?? '',
                    $item['department_or_company'] ?? '',
                    $item['location_name'] ?? '',
                    $item['host_name'] ?? '',
                    $item['phone'] ?? '',
                ])));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function sanitizeCsvCell(string $value): string
    {
        $trimmed = ltrim($value);
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
