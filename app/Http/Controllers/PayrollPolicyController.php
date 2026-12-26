<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PayrollGroup;
use App\Models\PayrollPolicy;
use App\Services\PayrollCycleService;
use App\Services\SettingService;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollPolicyController extends Controller
{
    use ResolvesTenantOrganization;

    public function __construct(private readonly PayrollCycleService $cycleService)
    {
    }

    /**
     * List payroll policies and groups for the user's organization.
     * Auto-provisions a default policy if none exists yet.
     */
    public function index(Request $request): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);
        $defaultPolicy = $this->ensureDefaultPolicy($orgId);

        $policies = PayrollPolicy::query()
            ->where('organization_id', $orgId)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $groups = PayrollGroup::query()
            ->where('organization_id', $orgId)
            ->with('policy:id,name,cycle_type,cutoff_1_end_day,cutoff_2_end_day')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'default_policy' => $defaultPolicy,
                'policies' => $policies,
                'groups' => $groups,
            ],
        ]);
    }

    /**
     * Create a new payroll policy.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePolicyPayload($request);
        $orgId = $this->resolveOrganizationId($request);

        $isMonthly = $validated['cycle_type'] === PayrollPolicy::CYCLE_MONTHLY;
        $isDefault = (bool) ($validated['is_default'] ?? false);

        $policy = DB::transaction(function () use ($orgId, $validated, $isMonthly, $isDefault) {
            $hasExistingDefault = PayrollPolicy::where('organization_id', $orgId)
                ->where('is_default', true)
                ->exists();

            if (! $hasExistingDefault) {
                $isDefault = true;
            } elseif ($isDefault) {
                PayrollPolicy::where('organization_id', $orgId)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return PayrollPolicy::create([
                'organization_id' => $orgId,
                'name' => $validated['name'] ?? ($isMonthly ? 'Monthly Payroll Policy' : 'Bi-Monthly Payroll Policy'),
                'cycle_type' => $validated['cycle_type'],
                'cutoff_1_end_day' => $isMonthly ? null : (int) $validated['cutoff_1_end_day'],
                'cutoff_2_end_day' => $isMonthly ? null : (int) $validated['cutoff_2_end_day'],
                'pay_day_1' => isset($validated['pay_day_1']) ? (int) $validated['pay_day_1'] : null,
                'pay_day_2' => $isMonthly ? null : (isset($validated['pay_day_2']) ? (int) $validated['pay_day_2'] : null),
                'working_days_per_year' => (int) ($validated['working_days_per_year'] ?? 261),
                'rate_divisor_mode' => $validated['rate_divisor_mode'] ?? 'working_days_per_year',
                'high_absence_fallback_threshold' => (float) ($validated['high_absence_fallback_threshold'] ?? 0.50),
                'standard_hours_per_day' => (float) ($validated['standard_hours_per_day'] ?? 8.00),
                'night_diff_start' => $this->normalizeTime($validated['night_diff_start'] ?? null, '22:00:00'),
                'night_diff_end' => $this->normalizeTime($validated['night_diff_end'] ?? null, '06:00:00'),
                'night_diff_rate' => (float) ($validated['night_diff_rate'] ?? 0.1000),
                'min_net_pay_floor' => (float) ($validated['min_net_pay_floor'] ?? 0.00),
                'tax_regime' => $validated['tax_regime'] ?? 'PH_TRAIN_2023',
                'incomplete_punch_policy' => $validated['incomplete_punch_policy'] ?? 'block_run',
                'overtime_approval_mode' => $validated['overtime_approval_mode'] ?? 'pre_approved_only',
                'rest_day_is_paid_if_unworked' => (bool) ($validated['rest_day_is_paid_if_unworked'] ?? false),
                'special_non_working_paid_unworked' => (bool) ($validated['special_non_working_paid_unworked'] ?? false),
                'ot_multipliers' => $validated['ot_multipliers'] ?? PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
                'effective_from' => $validated['effective_from'] ?? Carbon::now()->toDateString(),
                'is_default' => $isDefault,
            ]);
        });

        if ($policy->is_default) {
            $this->syncSettingsMirror($policy, $orgId);
        }

        $this->recordAudit($request, 'payroll_policy.created', $policy);

        return response()->json([
            'success' => true,
            'message' => 'Payroll policy created successfully.',
            'data' => $policy,
        ], 201);
    }

    /**
     * Update an existing payroll policy.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);
        $policy = PayrollPolicy::where('organization_id', $orgId)->findOrFail($id);

        $validated = $this->validatePolicyPayload($request, $policy);
        $isMonthly = $validated['cycle_type'] === PayrollPolicy::CYCLE_MONTHLY;
        $setDefault = array_key_exists('is_default', $validated) ? (bool) $validated['is_default'] : $policy->is_default;

        DB::transaction(function () use ($orgId, $policy, $validated, $isMonthly, $setDefault) {
            if ($setDefault && ! $policy->is_default) {
                PayrollPolicy::where('organization_id', $orgId)
                    ->where('id', '!=', $policy->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $policy->fill([
                'name' => $validated['name'] ?? $policy->name,
                'cycle_type' => $validated['cycle_type'],
                'cutoff_1_end_day' => $isMonthly ? null : (int) $validated['cutoff_1_end_day'],
                'cutoff_2_end_day' => $isMonthly ? null : (int) $validated['cutoff_2_end_day'],
                'pay_day_1' => array_key_exists('pay_day_1', $validated)
                    ? ($validated['pay_day_1'] !== null ? (int) $validated['pay_day_1'] : null)
                    : $policy->pay_day_1,
                'pay_day_2' => $isMonthly
                    ? null
                    : (array_key_exists('pay_day_2', $validated)
                        ? ($validated['pay_day_2'] !== null ? (int) $validated['pay_day_2'] : null)
                        : $policy->pay_day_2),
                'working_days_per_year' => isset($validated['working_days_per_year'])
                    ? (int) $validated['working_days_per_year']
                    : $policy->working_days_per_year,
                'rate_divisor_mode' => $validated['rate_divisor_mode'] ?? $policy->rate_divisor_mode ?? 'working_days_per_year',
                'high_absence_fallback_threshold' => array_key_exists('high_absence_fallback_threshold', $validated)
                    ? (float) $validated['high_absence_fallback_threshold']
                    : $policy->high_absence_fallback_threshold,
                'standard_hours_per_day' => isset($validated['standard_hours_per_day'])
                    ? (float) $validated['standard_hours_per_day']
                    : $policy->standard_hours_per_day,
                'night_diff_start' => array_key_exists('night_diff_start', $validated)
                    ? $this->normalizeTime($validated['night_diff_start'], $policy->night_diff_start ?? '22:00:00')
                    : $policy->night_diff_start,
                'night_diff_end' => array_key_exists('night_diff_end', $validated)
                    ? $this->normalizeTime($validated['night_diff_end'], $policy->night_diff_end ?? '06:00:00')
                    : $policy->night_diff_end,
                'night_diff_rate' => array_key_exists('night_diff_rate', $validated)
                    ? (float) $validated['night_diff_rate']
                    : $policy->night_diff_rate,
                'min_net_pay_floor' => array_key_exists('min_net_pay_floor', $validated)
                    ? (float) $validated['min_net_pay_floor']
                    : $policy->min_net_pay_floor,
                'tax_regime' => $validated['tax_regime'] ?? $policy->tax_regime ?? 'PH_TRAIN_2023',
                'incomplete_punch_policy' => $validated['incomplete_punch_policy'] ?? $policy->incomplete_punch_policy,
                'overtime_approval_mode' => $validated['overtime_approval_mode'] ?? $policy->overtime_approval_mode,
                'rest_day_is_paid_if_unworked' => array_key_exists('rest_day_is_paid_if_unworked', $validated)
                    ? (bool) $validated['rest_day_is_paid_if_unworked']
                    : (bool) $policy->rest_day_is_paid_if_unworked,
                'special_non_working_paid_unworked' => array_key_exists('special_non_working_paid_unworked', $validated)
                    ? (bool) $validated['special_non_working_paid_unworked']
                    : (bool) $policy->special_non_working_paid_unworked,
                'ot_multipliers' => array_key_exists('ot_multipliers', $validated) && is_array($validated['ot_multipliers'])
                    ? $validated['ot_multipliers']
                    : $policy->ot_multipliers,
                'effective_from' => $validated['effective_from'] ?? $policy->effective_from,
                'is_default' => $setDefault,
            ]);
            $policy->save();
        });

        $policy->refresh();

        if ($policy->is_default) {
            $this->syncSettingsMirror($policy, $orgId);
        }

        $this->recordAudit($request, 'payroll_policy.updated', $policy);

        return response()->json([
            'success' => true,
            'message' => 'Payroll policy updated successfully.',
            'data' => $policy,
        ]);
    }

    /**
     * Live 12-month (or single-month) cycle period preview with end-of-month clamping highlights.
     */
    public function previewCycles(Request $request): JsonResponse
    {
        $cycleType = (string) $request->query('cycle_type', PayrollPolicy::CYCLE_BIMONTHLY);
        $year = (int) $request->query('year', Carbon::now()->year);
        $month = $request->query('month') !== null && $request->query('month') !== ''
            ? (int) $request->query('month')
            : null;
        $cutoff1 = $request->query('cutoff_1_end_day') !== null && $request->query('cutoff_1_end_day') !== ''
            ? (int) $request->query('cutoff_1_end_day')
            : null;
        $cutoff2 = $request->query('cutoff_2_end_day') !== null && $request->query('cutoff_2_end_day') !== ''
            ? (int) $request->query('cutoff_2_end_day')
            : null;
        $payDay1 = $request->query('pay_day_1') !== null && $request->query('pay_day_1') !== ''
            ? (int) $request->query('pay_day_1')
            : null;
        $payDay2 = $request->query('pay_day_2') !== null && $request->query('pay_day_2') !== ''
            ? (int) $request->query('pay_day_2')
            : null;

        $validator = Validator::make([
            'cycle_type' => $cycleType,
            'year' => $year,
            'month' => $month,
            'cutoff_1_end_day' => $cutoff1,
            'cutoff_2_end_day' => $cutoff2,
        ], [
            'cycle_type' => ['required', 'in:monthly,bi-monthly'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'cutoff_1_end_day' => ['nullable', 'integer'],
            'cutoff_2_end_day' => ['nullable', 'integer'],
        ]);

        $validator->after(function ($v) use ($cycleType, $cutoff1, $cutoff2) {
            if ($cycleType === PayrollPolicy::CYCLE_BIMONTHLY) {
                if ($cutoff1 === null || $cutoff1 < 1 || $cutoff1 > 27) {
                    $v->errors()->add(
                        'cutoff_1_end_day',
                        'First cut-off end day must be between 1 and 27 so the second cut-off remains non-empty in 28-day February.'
                    );
                }
                if ($cutoff2 === null || $cutoff2 > 31 || ($cutoff1 !== null && $cutoff2 <= $cutoff1)) {
                    $v->errors()->add(
                        'cutoff_2_end_day',
                        'Second cut-off end day must be strictly greater than the first cut-off end day. For cross-month cycles such as 26th–10th and 11th–25th, enter Cut-Off 1 End = 10 and Cut-Off 2 End = 25.'
                    );
                }
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $periods = $this->cycleService->previewPeriods(
            $cycleType,
            $year,
            $month,
            $cycleType === PayrollPolicy::CYCLE_MONTHLY ? null : $cutoff1,
            $cycleType === PayrollPolicy::CYCLE_MONTHLY ? null : $cutoff2,
            $payDay1,
            $cycleType === PayrollPolicy::CYCLE_MONTHLY ? null : $payDay2
        );

        return response()->json([
            'success' => true,
            'data' => [
                'cycle_type' => $cycleType,
                'year' => $year,
                'month' => $month,
                'cutoff_1_end_day' => $cycleType === PayrollPolicy::CYCLE_MONTHLY ? null : $cutoff1,
                'cutoff_2_end_day' => $cycleType === PayrollPolicy::CYCLE_MONTHLY ? null : $cutoff2,
                'periods' => $periods,
            ],
        ]);
    }

    /**
     * List payroll groups for the current organization.
     */
    public function listGroups(Request $request): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);

        $groups = PayrollGroup::query()
            ->where('organization_id', $orgId)
            ->with('policy:id,name,cycle_type,cutoff_1_end_day,cutoff_2_end_day')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $groups,
        ]);
    }

    /**
     * Create a new payroll group scoped to the current organization.
     */
    public function storeGroup(Request $request): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('payroll_groups', 'code')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'payroll_policy_id' => [
                'required',
                'integer',
                Rule::exists('payroll_policies', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $group = PayrollGroup::create([
            'organization_id' => $orgId,
            'payroll_policy_id' => (int) $validated['payroll_policy_id'],
            'name' => trim($validated['name']),
            'code' => trim($validated['code']),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $group->load('policy:id,name,cycle_type,cutoff_1_end_day,cutoff_2_end_day');
        $this->recordAudit($request, 'payroll_group.created', $group);

        return response()->json([
            'success' => true,
            'message' => 'Payroll group created successfully.',
            'data' => $group,
        ], 201);
    }

    /**
     * Update an existing payroll group scoped to the current organization.
     */
    public function updateGroup(Request $request, int $id): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);
        $group = PayrollGroup::where('organization_id', $orgId)->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:128'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:64',
                Rule::unique('payroll_groups', 'code')
                    ->where(fn ($q) => $q->where('organization_id', $orgId))
                    ->ignore($group->id),
            ],
            'payroll_policy_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('payroll_policies', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $group->fill([
            'name' => isset($validated['name']) ? trim($validated['name']) : $group->name,
            'code' => isset($validated['code']) ? trim($validated['code']) : $group->code,
            'payroll_policy_id' => isset($validated['payroll_policy_id']) ? (int) $validated['payroll_policy_id'] : $group->payroll_policy_id,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $group->is_active,
        ]);
        $group->save();

        $group->load('policy:id,name,cycle_type,cutoff_1_end_day,cutoff_2_end_day');
        $this->recordAudit($request, 'payroll_group.updated', $group);

        return response()->json([
            'success' => true,
            'message' => 'Payroll group updated successfully.',
            'data' => $group,
        ]);
    }

    /**
     * Delete a payroll group unless referenced by payroll runs or compensation profiles.
     */
    public function destroyGroup(Request $request, int $id): JsonResponse
    {
        $orgId = $this->resolveOrganizationId($request);
        $group = PayrollGroup::where('organization_id', $orgId)->findOrFail($id);

        $inRuns = Schema::hasTable('payroll_runs')
            && DB::table('payroll_runs')->where('payroll_group_id', $group->id)->exists();
        $inProfiles = Schema::hasTable('employee_compensation_profiles')
            && DB::table('employee_compensation_profiles')->where('payroll_group_id', $group->id)->exists();

        if ($inRuns || $inProfiles) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete payroll group because it is referenced by payroll runs or employee compensation profiles.',
            ], 422);
        }

        $this->recordAudit($request, 'payroll_group.deleted', $group);
        $group->delete();

        return response()->json([
            'success' => true,
            'message' => 'Payroll group deleted successfully.',
        ]);
    }

    /**
     * Validate policy create/update payload with exact R1 HTTP 422 messages and R2 policy fields.
     */
    private function validatePolicyPayload(Request $request, ?PayrollPolicy $existing = null): array
    {
        $data = $request->all();
        $cycleType = $data['cycle_type'] ?? $existing?->cycle_type;

        $validator = Validator::make($data, [
            'name' => ['sometimes', 'string', 'max:128'],
            'cycle_type' => ['required', 'in:monthly,bi-monthly'],
            'cutoff_1_end_day' => ['nullable', 'integer'],
            'cutoff_2_end_day' => ['nullable', 'integer'],
            'pay_day_1' => ['nullable', 'integer', 'min:1', 'max:31'],
            'pay_day_2' => ['nullable', 'integer', 'min:1', 'max:31'],
            'working_days_per_year' => ['sometimes', 'integer', 'min:1', 'max:366'],
            'rate_divisor_mode' => ['sometimes', 'in:working_days_per_year,actual_period_days'],
            'high_absence_fallback_threshold' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'standard_hours_per_day' => ['sometimes', 'numeric', 'gt:0', 'max:24'],
            'night_diff_start' => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'night_diff_end' => ['sometimes', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'night_diff_rate' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'min_net_pay_floor' => ['sometimes', 'numeric', 'min:0'],
            'tax_regime' => ['sometimes', 'string', 'max:64'],
            'incomplete_punch_policy' => ['sometimes', 'in:block_run,treat_as_absent,treat_as_half_day'],
            'overtime_approval_mode' => ['sometimes', 'in:auto,pre_approved_only'],
            'rest_day_is_paid_if_unworked' => ['sometimes', 'boolean'],
            'special_non_working_paid_unworked' => ['sometimes', 'boolean'],
            'ot_multipliers' => ['sometimes', 'nullable', 'array'],
            'ot_multipliers.*' => ['required', 'array'],
            'ot_multipliers.*.work' => ['sometimes', 'numeric', 'min:0'],
            'ot_multipliers.*.ot' => ['sometimes', 'numeric', 'min:0'],
            'ot_multipliers.*.nd' => ['sometimes', 'numeric', 'min:0'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($v) use ($cycleType, $data) {
            if ($cycleType === PayrollPolicy::CYCLE_BIMONTHLY) {
                $d1 = isset($data['cutoff_1_end_day']) && $data['cutoff_1_end_day'] !== ''
                    ? (int) $data['cutoff_1_end_day']
                    : null;
                $d2 = isset($data['cutoff_2_end_day']) && $data['cutoff_2_end_day'] !== ''
                    ? (int) $data['cutoff_2_end_day']
                    : null;

                if ($d1 === null || $d1 < 1 || $d1 > 27) {
                    $v->errors()->add(
                        'cutoff_1_end_day',
                        'First cut-off end day must be between 1 and 27 so the second cut-off remains non-empty in 28-day February.'
                    );
                }

                if ($d2 === null || $d2 > 31 || ($d1 !== null && $d2 <= $d1)) {
                    $v->errors()->add(
                        'cutoff_2_end_day',
                        'Second cut-off end day must be strictly greater than the first cut-off end day. For cross-month cycles such as 26th–10th and 11th–25th, enter Cut-Off 1 End = 10 and Cut-Off 2 End = 25.'
                    );
                }
            }
        });

        return $validator->validate();
    }

    private function resolveOrganizationId(Request $request): int
    {
        $orgId = $this->resolveTenantOrganizationId($request) ?? $request->user()?->organization_id;
        if ($orgId) {
            return (int) $orgId;
        }

        $org = Organization::firstOrCreate(
            ['code' => 'DEFAULT-ORG'],
            [
                'name' => 'Default Organization',
                'timezone' => config('app.timezone', 'Asia/Manila'),
                'is_active' => true,
            ]
        );

        return (int) $org->id;
    }

    private function ensureDefaultPolicy(int $orgId): PayrollPolicy
    {
        $existing = PayrollPolicy::where('organization_id', $orgId)
            ->where('is_default', true)
            ->first();

        if ($existing) {
            return $existing;
        }

        $cycleType = (string) SettingService::get('payroll.cycle_type', PayrollPolicy::CYCLE_BIMONTHLY, $orgId);
        if (! in_array($cycleType, [PayrollPolicy::CYCLE_MONTHLY, PayrollPolicy::CYCLE_BIMONTHLY], true)) {
            $cycleType = PayrollPolicy::CYCLE_BIMONTHLY;
        }

        $d1 = $cycleType === PayrollPolicy::CYCLE_MONTHLY
            ? null
            : (int) SettingService::get('payroll.cutoff_1_end_day', 15, $orgId);
        $d2 = $cycleType === PayrollPolicy::CYCLE_MONTHLY
            ? null
            : (int) SettingService::get('payroll.cutoff_2_end_day', 31, $orgId);

        return PayrollPolicy::create([
            'organization_id' => $orgId,
            'name' => 'Default Organization Payroll Policy',
            'cycle_type' => $cycleType,
            'cutoff_1_end_day' => $d1,
            'cutoff_2_end_day' => $d2,
            'ot_multipliers' => PayrollPolicy::DEFAULT_OT_MULTIPLIERS,
            'effective_from' => Carbon::now()->toDateString(),
            'is_default' => true,
        ]);
    }

    private function syncSettingsMirror(PayrollPolicy $policy, int $orgId): void
    {
        SettingService::set('payroll.cycle_type', $policy->cycle_type, $orgId, 'string');
        if ($policy->cycle_type === PayrollPolicy::CYCLE_BIMONTHLY) {
            SettingService::set('payroll.cutoff_1_end_day', $policy->cutoff_1_end_day, $orgId, 'integer');
            SettingService::set('payroll.cutoff_2_end_day', $policy->cutoff_2_end_day, $orgId, 'integer');
        }
    }

    private function normalizeTime(?string $value, string $fallback): string
    {
        if (! $value) {
            return $fallback;
        }
        $trimmed = trim($value);

        return strlen($trimmed) === 5 ? $trimmed.':00' : $trimmed;
    }

    private function recordAudit(Request $request, string $action, Model $model): void
    {
        try {
            if (class_exists(AuditLog::class)) {
                AuditLog::create([
                    'user_id' => $request->user()?->id,
                    'action' => $action,
                    'model_type' => $model::class,
                    'model_id' => $model->getKey(),
                    'new_values' => $model->toArray(),
                    'ip_address' => $request->ip(),
                ]);
            }
        } catch (\Throwable) {
            // Non-blocking audit trail
        }
    }
}
