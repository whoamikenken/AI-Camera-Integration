<?php

namespace App\Jobs;

use App\Models\AccessLog;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Personnel;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AttendanceProcessingService;
use App\Services\NotificationService;
use App\Services\SettingService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProcessAttendancePunchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public AccessLog $accessLog
    ) {}

    public function handle(AttendanceProcessingService $service): void
    {
        // 1. Verify status & whitelist person_type check
        if ((int) $this->accessLog->verify_status !== 1) {
            return;
        }

        if ((int) ($this->accessLog->person_type ?? 0) !== 0) {
            return;
        }

        // 2. Visitor exclusion & defensive webhook resolution
        if ($this->accessLog->visitor_id !== null || $this->accessLog->visit_id !== null) {
            return;
        }

        $customizeId = $this->accessLog->customize_id;
        $personUuid = $this->accessLog->person_uuid;

        if ($customizeId !== null && (int) $customizeId >= 900000) {
            $this->backfillVisitorLinks((int) $customizeId);

            return;
        }

        if ($customizeId !== null) {
            $matchedVisitor = Visitor::where('camera_person_sn', (string) $customizeId)->first();
            if ($matchedVisitor) {
                $visit = Visit::where('visitor_id', $matchedVisitor->id)
                    ->whereIn('status', ['expected', 'checked_in', 'overstayed'])
                    ->latest('id')
                    ->first();
                $this->accessLog->update([
                    'visitor_id' => $matchedVisitor->id,
                    'visit_id' => $visit?->id,
                ]);

                return;
            }
        }

        if (! $customizeId && ! $personUuid) {
            Log::info("No customize_id or person_uuid on access log #{$this->accessLog->id}");

            return;
        }

        // 3. Device trust & role gate
        $device = $this->accessLog->device ?? Device::where('device_id', $this->accessLog->device_id)->first();
        if (! $device || ! $device->is_active || $device->device_role === 'visitor_kiosk') {
            return;
        }

        // 4. Identity resolution (customize_id -> person_uuid -> legacy employee_code)
        [$employeeId, $personnelId] = $this->resolveIdentity($customizeId, $personUuid);

        if (! $employeeId) {
            Log::info("No employee linked for access log #{$this->accessLog->id}");

            return;
        }

        $employee = Employee::find($employeeId);
        if (! $employee) {
            if ($customizeId) {
                Cache::forget("emp_custom_id:{$customizeId}");
            }
            Log::info("Employee #{$employeeId} not found in database for access log #{$this->accessLog->id}");

            return;
        }

        if ($personnelId) {
            $personnel = Cache::remember("personnel_cache:{$personnelId}", 3600, function () use ($personnelId) {
                return Personnel::find($personnelId);
            });
            if ($personnel) {
                $employee->setRelation('personnel', $personnel);
            }
        }

        // 5. Tenant organization boundary check
        if ($device->organization_id && $employee->organization_id && (int) $device->organization_id !== (int) $employee->organization_id) {
            Log::warning("Cross-tenant punch blocked for employee #{$employee->id} on device {$device->device_id}");

            return;
        }

        $orgId = $employee->organization_id ?? $device->organization_id;

        // 6. Auto-process setting check
        if (! filter_var(SettingService::get('attendance.auto_process', true, $orgId), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        // 7. Biometric similarity threshold (NULL allowed for ID card swipes)
        $minSimilarity = (float) (SettingService::get('attendance.min_similarity_threshold', 75.00, $orgId) ?? 75.00);
        if ($this->accessLog->similarity !== null && (float) $this->accessLog->similarity < $minSimilarity) {
            return;
        }

        // 8. Normalize timestamp & enforce strict tenure guard
        $tz = $service->resolveEmployeeTimezone($employee);
        $rawPunchTime = $this->accessLog->captured_at ?? now();
        $localPunchTime = ($rawPunchTime instanceof Carbon ? $rawPunchTime->copy() : Carbon::parse($rawPunchTime))
            ->setTimezone($tz);

        $workDateStr = $service->resolveWorkDate($employee, $localPunchTime, $device)->toDateString();

        if (! $this->passesTenureGuard($employee, $workDateStr)) {
            $empName = trim("{$employee->first_name} {$employee->last_name}") ?: $employee->employee_code;
            NotificationService::notifyRolesThrottled(
                "ineligible_scan:{$employee->id}:{$workDateStr}",
                300,
                ['super-admin', 'admin', 'hr-manager', 'security'],
                'Ineligible Employee Access Scan',
                "{$empName} ({$employee->employment_status}) scanned at {$device->name} on {$workDateStr}; excluded from attendance.",
                'warning',
                'access',
                '#logs',
                [
                    'employee_id' => $employee->id,
                    'access_log_id' => $this->accessLog->id,
                    'employment_status' => $employee->employment_status,
                    'work_date' => $workDateStr,
                ]
            );

            return;
        }

        $service->processPunch(
            employee: $employee,
            punchTime: $localPunchTime,
            direction: null,
            device: $device,
            accessLog: $this->accessLog,
            source: 'camera_auto'
        );
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolveIdentity(mixed $customizeId, ?string $personUuid): array
    {
        if ($customizeId) {
            $cacheKey = "emp_custom_id:{$customizeId}";
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && array_key_exists('employee_id', $cached)) {
                if (! empty($cached['employee_id']) || ! $personUuid) {
                    return [$cached['employee_id'], $cached['personnel_id'] ?? null];
                }
            } else {
                $personnel = Personnel::where('customize_id', $customizeId)->first();
                $employee = $personnel
                    ? Employee::where('personnel_id', $personnel->id)->first()
                    : null;

                if (! $employee) {
                    $employee = Employee::where('employee_code', (string) $customizeId)
                        ->orWhere('id', $customizeId)
                        ->first();
                }

                if ($employee) {
                    $resolved = [
                        'employee_id' => $employee->id,
                        'personnel_id' => $personnel?->id ?? $employee->personnel_id,
                    ];
                    Cache::put($cacheKey, $resolved, 3600);

                    return [$resolved['employee_id'], $resolved['personnel_id']];
                }

                Cache::put($cacheKey, ['employee_id' => null, 'personnel_id' => null], 60);
            }
        }

        if ($personUuid) {
            $personnel = Personnel::where('person_uuid', $personUuid)->first();
            if ($personnel) {
                $employee = Employee::where('personnel_id', $personnel->id)->first();
                if ($employee) {
                    return [$employee->id, $personnel->id];
                }
            }
        }

        return [null, null];
    }

    private function passesTenureGuard(Employee $employee, string $workDateStr): bool
    {
        $status = $employee->employment_status;
        $statusOk = in_array($status, ['active', 'probation'], true)
            || (in_array($status, ['terminated', 'resigned'], true)
                && $employee->date_of_leaving !== null
                && $workDateStr <= $employee->date_of_leaving->toDateString());

        if (! $statusOk) {
            return false;
        }

        if ($employee->date_of_joining !== null && $workDateStr < $employee->date_of_joining->toDateString()) {
            return false;
        }

        if ($employee->date_of_leaving !== null && $workDateStr > $employee->date_of_leaving->toDateString()) {
            return false;
        }

        return true;
    }

    private function backfillVisitorLinks(int $customizeId): void
    {
        $visitor = Visitor::where('camera_person_sn', (string) $customizeId)->first();
        if (! $visitor) {
            return;
        }

        $visit = Visit::where('visitor_id', $visitor->id)
            ->whereIn('status', ['expected', 'checked_in', 'overstayed'])
            ->latest('id')
            ->first();

        $this->accessLog->update([
            'visitor_id' => $visitor->id,
            'visit_id' => $visit?->id,
        ]);
    }
}
