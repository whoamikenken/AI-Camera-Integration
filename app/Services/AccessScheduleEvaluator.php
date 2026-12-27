<?php

namespace App\Services;

use App\Models\AccessLog;
use App\Models\AccessScheduleRule;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceAlert;
use App\Models\Personnel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AccessScheduleEvaluator
{
    public const ACTIVE_RULES_CACHE_KEY = 'has_active_access_schedule_rules';

    public const CACHE_VERSION_KEY = 'access_schedule_rules_cache_version';

    public const CACHE_TTL_SECONDS = 300;

    /**
     * Fast-path check for whether any active AccessScheduleRule exists.
     */
    public function hasActiveScheduleRules(): bool
    {
        return (bool) Cache::remember(
            self::ACTIVE_RULES_CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            static fn (): bool => AccessScheduleRule::active()->exists()
        );
    }

    /**
     * Invalidate cached active-rule flag and per-(device, customize_id) evaluation lookups.
     */
    public static function invalidateCache(): void
    {
        Cache::forget(self::ACTIVE_RULES_CACHE_KEY);
        $nextVersion = ((int) Cache::get(self::CACHE_VERSION_KEY, 1)) + 1;
        Cache::put(self::CACHE_VERSION_KEY, $nextVersion, 86400);
    }
    /**
     * Resolve active schedule rules attached to a personnel + device assignment across active access groups.
     *
     * Returns:
     * - has_unrestricted_grant: true if at least one active access group grants access to this device without a schedule rule
     * - rules: Collection<int, AccessScheduleRule> of active schedule rules attached to direct grants for this device
     *
     * @return array{has_unrestricted_grant: bool, rules: Collection<int, AccessScheduleRule>}
     */
    public function resolveAssignmentRules(Personnel $personnel, Device $device): array
    {
        $directRows = DB::table('access_group_personnel as agp')
            ->join('access_groups as ag', 'ag.id', '=', 'agp.access_group_id')
            ->join('access_group_device as agd', 'agd.access_group_id', '=', 'ag.id')
            ->where('agp.personnel_id', $personnel->id)
            ->where('agd.device_id', $device->id)
            ->where('ag.is_active', true)
            ->get(['agp.access_group_id', 'agp.schedule_rule_id']);

        $hasUnrestrictedGrant = false;
        $ruleIds = [];

        foreach ($directRows as $row) {
            if ($row->schedule_rule_id === null) {
                $hasUnrestrictedGrant = true;
            } else {
                $ruleIds[] = (int) $row->schedule_rule_id;
            }
        }

        if (! $hasUnrestrictedGrant) {
            $employee = $personnel->relationLoaded('employee')
                ? $personnel->employee
                : $personnel->employee()->select(['id', 'personnel_id', 'department_id'])->first();

            if ($employee && $employee->department_id) {
                $deptId = (int) $employee->department_id;
                $deptIds = array_merge([$deptId], Department::getAncestorIdsFor($deptId));

                $hasDeptGrant = DB::table('access_group_department as agdept')
                    ->join('access_groups as ag', 'ag.id', '=', 'agdept.access_group_id')
                    ->join('access_group_device as agd', 'agd.access_group_id', '=', 'ag.id')
                    ->whereIn('agdept.department_id', $deptIds)
                    ->where('agd.device_id', $device->id)
                    ->where('ag.is_active', true)
                    ->exists();

                if ($hasDeptGrant) {
                    $hasUnrestrictedGrant = true;
                }
            }
        }

        $ruleIds = array_values(array_unique($ruleIds));
        $rules = empty($ruleIds)
            ? collect()
            : AccessScheduleRule::active()->whereIn('id', $ruleIds)->get();

        return [
            'has_unrestricted_grant' => $hasUnrestrictedGrant,
            'rules' => $rules,
        ];
    }

    /**
     * Compute the active (or next upcoming) time-bounded validBegin / validEnd window
     * for a personnel + device assignment.
     *
     * Returns null if no active schedule rule restricts this assignment.
     *
     * @return array{temp_valid: int, valid_begin: Carbon, valid_end: Carbon, rule: AccessScheduleRule}|null
     */
    public function computeValidWindow(Personnel $personnel, Device $device, ?Carbon $referenceTime = null): ?array
    {
        $resolved = $this->resolveAssignmentRules($personnel, $device);

        if ($resolved['has_unrestricted_grant'] || $resolved['rules']->isEmpty()) {
            return null;
        }

        $ref = $referenceTime ? $referenceTime->copy() : now();
        $activeCandidates = [];
        $upcomingCandidates = [];

        foreach ($resolved['rules'] as $rule) {
            $window = $this->computeWindowForRule($rule, $ref);
            if (! $window) {
                continue;
            }

            $refInRuleTz = $ref->copy()->setTimezone($window['valid_begin']->getTimezone());
            if ($refInRuleTz->betweenIncluded($window['valid_begin'], $window['valid_end'])) {
                $activeCandidates[] = $window;
            } else {
                $upcomingCandidates[] = $window;
            }
        }

        if (! empty($activeCandidates)) {
            usort($activeCandidates, fn (array $a, array $b) => $b['valid_end']->timestamp <=> $a['valid_end']->timestamp);

            return $activeCandidates[0];
        }

        if (! empty($upcomingCandidates)) {
            usort($upcomingCandidates, fn (array $a, array $b) => $a['valid_begin']->timestamp <=> $b['valid_begin']->timestamp);

            return $upcomingCandidates[0];
        }

        return null;
    }

    /**
     * Compute the current active window (if inside) or next upcoming window for a single rule.
     *
     * @return array{temp_valid: int, valid_begin: Carbon, valid_end: Carbon, rule: AccessScheduleRule}|null
     */
    public function computeWindowForRule(AccessScheduleRule $rule, ?Carbon $referenceTime = null): ?array
    {
        if (! $rule->is_active) {
            return null;
        }

        $days = $rule->normalizedDaysOfWeek();
        if (empty($days)) {
            return null;
        }

        $tz = $this->resolveTimezone($rule->timezone);
        $ref = ($referenceTime ? $referenceTime->copy() : now())->setTimezone($tz);

        [$startH, $startM, $startS] = $this->parseTimeParts($rule->start_time);
        [$endH, $endM, $endS] = $this->parseTimeParts($rule->end_time);

        $startTotalSec = ($startH * 3600) + ($startM * 60) + $startS;
        $endTotalSec = ($endH * 3600) + ($endM * 60) + $endS;
        $isOvernight = $endTotalSec <= $startTotalSec;

        // Start at -1 to capture an overnight window that began yesterday and is still active today.
        for ($offset = -1; $offset <= 7; $offset++) {
            $candidateDay = $ref->copy()->startOfDay()->addDays($offset);
            if (! in_array($candidateDay->dayOfWeekIso, $days, true)) {
                continue;
            }

            $begin = $candidateDay->copy()->setTime($startH, $startM, $startS);
            $end = $candidateDay->copy()->setTime($endH, $endM, $endS);
            if ($isOvernight) {
                $end->addDay();
            }

            if ($ref->lessThanOrEqualTo($end)) {
                return [
                    'temp_valid' => 1,
                    'valid_begin' => $begin,
                    'valid_end' => $end,
                    'rule' => $rule,
                ];
            }
        }

        return null;
    }

    /**
     * Check whether a specific timestamp falls inside a single schedule rule.
     */
    public function isWithinRule(AccessScheduleRule $rule, Carbon $timestamp): bool
    {
        return $this->isWithinRuleConfig(
            (bool) $rule->is_active,
            $rule->normalizedDaysOfWeek(),
            (string) $rule->start_time,
            (string) $rule->end_time,
            $rule->timezone,
            $timestamp
        );
    }

    /**
     * Check whether a timestamp falls inside a rule defined by raw scalar attributes.
     *
     * @param array<int, int> $days
     */
    protected function isWithinRuleConfig(
        bool $isActive,
        array $days,
        string $startTime,
        string $endTime,
        ?string $timezone,
        Carbon $timestamp
    ): bool {
        if (! $isActive || empty($days)) {
            return false;
        }

        $tz = $this->resolveTimezone($timezone);
        $local = $timestamp->copy()->setTimezone($tz);

        [$startH, $startM, $startS] = $this->parseTimeParts($startTime);
        [$endH, $endM, $endS] = $this->parseTimeParts($endTime);

        $todayStart = $local->copy()->setTime($startH, $startM, $startS);
        $todayEnd = $local->copy()->setTime($endH, $endM, $endS);

        $startTotalSec = ($startH * 3600) + ($startM * 60) + $startS;
        $endTotalSec = ($endH * 3600) + ($endM * 60) + $endS;
        $isOvernight = $endTotalSec <= $startTotalSec;

        if (! $isOvernight) {
            return in_array($local->dayOfWeekIso, $days, true)
                && $local->greaterThanOrEqualTo($todayStart)
                && $local->lessThanOrEqualTo($todayEnd);
        }

        // Overnight window (e.g., 22:00 -> 06:00)
        if (in_array($local->dayOfWeekIso, $days, true) && $local->greaterThanOrEqualTo($todayStart)) {
            return true;
        }

        $yesterdayIso = $local->copy()->subDay()->dayOfWeekIso;
        if (in_array($yesterdayIso, $days, true) && $local->lessThanOrEqualTo($todayEnd)) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a timestamp is allowed for a personnel + device assignment.
     * Returns true if no schedule rules restrict the assignment or if at least one active rule allows it.
     */
    public function isAllowedAt(Personnel $personnel, Device $device, Carbon $timestamp): bool
    {
        $resolved = $this->resolveAssignmentRules($personnel, $device);

        if ($resolved['has_unrestricted_grant'] || $resolved['rules']->isEmpty()) {
            return true;
        }

        foreach ($resolved['rules'] as $rule) {
            if ($this->isWithinRule($rule, $timestamp)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Evaluate an AccessLog verification event against assigned active schedule rules.
     * Emits a DeviceAlert (alert_type = 'UNAUTHORIZED_HOURS') when verified outside allowed days/hours.
     */
    public function evaluateAccessLog(AccessLog $accessLog): ?DeviceAlert
    {
        if (empty($accessLog->device_id) || empty($accessLog->customize_id)) {
            return null;
        }

        // Short-circuit immediately when no active schedule rules exist so telemetry ingestion
        // does not issue unnecessary personnel/device queries.
        if (! $this->hasActiveScheduleRules()) {
            return null;
        }

        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $cacheKey = sprintf(
            'access_schedule_eval:v%d:%s:%s',
            $version,
            $accessLog->device_id,
            $accessLog->customize_id
        );

        $context = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($accessLog): array {
            $device = Device::select(['id', 'device_id', 'name'])
                ->where('device_id', $accessLog->device_id)
                ->first();
            $personnel = Personnel::select(['id', 'customize_id', 'name'])
                ->where('customize_id', $accessLog->customize_id)
                ->first();

            if (! $device || ! $personnel) {
                return ['restricted' => false];
            }

            $resolved = $this->resolveAssignmentRules($personnel, $device);

            if ($resolved['has_unrestricted_grant'] || $resolved['rules']->isEmpty()) {
                return ['restricted' => false];
            }

            return [
                'restricted' => true,
                'device_id' => $device->device_id,
                'device_name' => $device->name,
                'personnel_id' => $personnel->id,
                'customize_id' => $personnel->customize_id,
                'personnel_name' => $personnel->name,
                'rules' => $resolved['rules']->map(fn (AccessScheduleRule $r) => [
                    'id' => $r->id,
                    'name' => $r->name,
                    'days_of_week' => $r->normalizedDaysOfWeek(),
                    'start_time' => (string) $r->start_time,
                    'end_time' => (string) $r->end_time,
                    'timezone' => $r->timezone,
                    'is_active' => (bool) $r->is_active,
                ])->values()->all(),
            ];
        });

        if (! ($context['restricted'] ?? false) || empty($context['rules'])) {
            return null;
        }

        $timestamp = $accessLog->captured_at
            ? Carbon::parse($accessLog->captured_at)
            : ($accessLog->created_at ? Carbon::parse($accessLog->created_at) : now());

        $rules = $context['rules'];

        foreach ($rules as $rule) {
            if ($this->isWithinRuleConfig(
                (bool) ($rule['is_active'] ?? true),
                $rule['days_of_week'] ?? [],
                (string) ($rule['start_time'] ?? '00:00'),
                (string) ($rule['end_time'] ?? '00:00'),
                $rule['timezone'] ?? null,
                $timestamp
            )) {
                return null;
            }
        }

        $ruleNames = array_column($rules, 'name');
        $ruleIds = array_values(array_column($rules, 'id'));
        $scheduleRulesPayload = array_values(array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'name' => $r['name'],
            'days_of_week' => $r['days_of_week'],
            'start_time' => $r['start_time'],
            'end_time' => $r['end_time'],
            'timezone' => $r['timezone'],
        ], $rules));

        return DeviceAlert::create([
            'device_id' => $context['device_id'],
            'alert_type' => 'UNAUTHORIZED_HOURS',
            'operator' => 'AccessScheduleEvaluator',
            'severity' => 'WARNING',
            'title' => sprintf('Unauthorized Hours Access: %s', $context['personnel_name']),
            'description' => sprintf(
                '%s verified at %s outside allowed schedule window(s): %s.',
                $context['personnel_name'],
                $context['device_name'],
                implode(', ', $ruleNames)
            ),
            'snap_pic_url' => $accessLog->getRawOriginal('snap_pic_url'),
            'scene_pic_url' => $accessLog->getRawOriginal('scene_pic_url'),
            'details' => [
                'access_log_id' => $accessLog->id,
                'personnel_id' => $context['personnel_id'],
                'customize_id' => $context['customize_id'],
                'person_name' => $context['personnel_name'],
                'verify_status' => $accessLog->verify_status,
                'schedule_rule_ids' => $ruleIds,
                'schedule_rules' => $scheduleRulesPayload,
            ],
            'status' => 'NEW',
            'captured_at' => $timestamp,
        ]);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    protected function parseTimeParts(string $time): array
    {
        $parts = explode(':', trim($time));

        return [
            isset($parts[0]) ? max(0, min(23, (int) $parts[0])) : 0,
            isset($parts[1]) ? max(0, min(59, (int) $parts[1])) : 0,
            isset($parts[2]) ? max(0, min(59, (int) $parts[2])) : 0,
        ];
    }

    protected function resolveTimezone(?string $timezone): string
    {
        if (! empty($timezone) && in_array($timezone, timezone_identifiers_list(), true)) {
            return $timezone;
        }

        return (string) config('app.timezone', 'UTC');
    }
}
