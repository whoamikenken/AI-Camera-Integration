<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeCompensationProfile;
use App\Traits\ResolvesTenantOrganization;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompensationProfileController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = EmployeeCompensationProfile::with([
            'employee:id,organization_id,department_id,designation_id,employee_code,first_name,last_name,employment_status',
            'employee.department:id,name',
            'payrollGroup:id,name,code,payroll_policy_id',
        ]);

        $this->scopeRelationToTenant($query, $request);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }
        if ($request->filled('payroll_group_id')) {
            $query->where('payroll_group_id', (int) $request->query('payroll_group_id'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = (int) $request->query('per_page', 30);

        return response()->json($query->orderByDesc('is_active')->orderByDesc('effective_from')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'payroll_group_id' => ['nullable', 'integer', 'exists:payroll_groups,id'],
            'pay_basis' => ['required', 'in:monthly,daily,hourly'],
            'base_rate' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'hourly_rate_override' => ['nullable', 'numeric', 'min:0'],
            'daily_rate_override' => ['nullable', 'numeric', 'min:0'],
            'tax_status' => ['nullable', 'in:standard,exempt,fixed_rate'],
            'fixed_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'statutory_profile' => ['nullable', 'array'],
            'sss_number' => ['nullable', 'string', 'max:32'],
            'philhealth_number' => ['nullable', 'string', 'max:32'],
            'pagibig_number' => ['nullable', 'string', 'max:32'],
            'tin_number' => ['nullable', 'string', 'max:32'],
            'payment_method' => ['nullable', 'in:bank_transfer,cash,check'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_account_name' => ['nullable', 'string', 'max:128'],
            'bank_account_last4' => ['nullable', 'string', 'max:8'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $employee = Employee::findOrFail((int) $validated['employee_id']);
        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        if (! empty($validated['payroll_group_id'])) {
            $groupValid = DB::table('payroll_groups')
                ->where('id', (int) $validated['payroll_group_id'])
                ->where('organization_id', $employee->organization_id)
                ->exists();
            if (! $groupValid) {
                return response()->json(['message' => 'Payroll group does not belong to employee organization.'], 422);
            }
        }

        $effectiveFrom = Carbon::parse($validated['effective_from'])->startOfDay();
        $closeDate = $effectiveFrom->copy()->subDay()->toDateString();

        $profile = DB::transaction(function () use ($validated, $employee, $effectiveFrom, $closeDate) {
            // Auto-close prior open profiles for this employee
            $priors = EmployeeCompensationProfile::where('employee_id', $employee->id)
                ->whereNull('effective_to')
                ->get();

            foreach ($priors as $prior) {
                $priorFrom = Carbon::parse($prior->effective_from)->startOfDay();
                $prior->update([
                    'effective_to' => $priorFrom->lte($effectiveFrom) ? $closeDate : $prior->effective_to,
                    'is_active' => false,
                ]);
            }

            return EmployeeCompensationProfile::create([
                'employee_id' => $employee->id,
                'payroll_group_id' => $validated['payroll_group_id'] ?? null,
                'pay_basis' => $validated['pay_basis'],
                'base_rate' => (float) $validated['base_rate'],
                'currency' => strtoupper((string) ($validated['currency'] ?? 'PHP')),
                'hourly_rate_override' => $validated['hourly_rate_override'] ?? null,
                'daily_rate_override' => $validated['daily_rate_override'] ?? null,
                'tax_status' => $validated['tax_status'] ?? 'standard',
                'fixed_tax_rate' => $validated['fixed_tax_rate'] ?? null,
                'statutory_profile' => $validated['statutory_profile'] ?? ['sss' => true, 'philhealth' => true, 'pagibig' => true],
                'sss_number' => $validated['sss_number'] ?? null,
                'philhealth_number' => $validated['philhealth_number'] ?? null,
                'pagibig_number' => $validated['pagibig_number'] ?? null,
                'tin_number' => $validated['tin_number'] ?? null,
                'payment_method' => $validated['payment_method'] ?? 'bank_transfer',
                'bank_name' => $validated['bank_name'] ?? null,
                'bank_account_number' => $validated['bank_account_number'] ?? null,
                'bank_account_name' => $validated['bank_account_name'] ?? null,
                'bank_account_last4' => $validated['bank_account_last4']
                    ?? (! empty($validated['bank_account_number']) ? substr(preg_replace('/\D+/', '', (string) $validated['bank_account_number']) ?: (string) $validated['bank_account_number'], -4) : null),
                'effective_from' => $effectiveFrom->toDateString(),
                'effective_to' => $validated['effective_to'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Compensation profile saved.',
            'data' => $profile->load(['employee', 'payrollGroup']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $profile = EmployeeCompensationProfile::with('employee')->findOrFail($id);

        if (! $this->canAccessTenantOrg($request, $profile->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to compensation profile outside your organization.'], 403);
        }

        $validated = $request->validate([
            'payroll_group_id' => ['nullable', 'integer', 'exists:payroll_groups,id'],
            'pay_basis' => ['sometimes', 'required', 'in:monthly,daily,hourly'],
            'base_rate' => ['sometimes', 'required', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'hourly_rate_override' => ['nullable', 'numeric', 'min:0'],
            'daily_rate_override' => ['nullable', 'numeric', 'min:0'],
            'tax_status' => ['sometimes', 'in:standard,exempt,fixed_rate'],
            'fixed_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'statutory_profile' => ['sometimes', 'array'],
            'sss_number' => ['nullable', 'string', 'max:32'],
            'philhealth_number' => ['nullable', 'string', 'max:32'],
            'pagibig_number' => ['nullable', 'string', 'max:32'],
            'tin_number' => ['nullable', 'string', 'max:32'],
            'payment_method' => ['sometimes', 'in:bank_transfer,cash,check'],
            'bank_name' => ['nullable', 'string', 'max:128'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_account_name' => ['nullable', 'string', 'max:128'],
            'bank_account_last4' => ['nullable', 'string', 'max:8'],
            'effective_from' => ['sometimes', 'required', 'date'],
            'effective_to' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $newFrom = $validated['effective_from'] ?? ($profile->effective_from instanceof Carbon ? $profile->effective_from->toDateString() : $profile->effective_from);
        $newTo = array_key_exists('effective_to', $validated)
            ? $validated['effective_to']
            : ($profile->effective_to instanceof Carbon ? $profile->effective_to->toDateString() : $profile->effective_to);
        if ($newFrom && $newTo && Carbon::parse($newTo)->lt(Carbon::parse($newFrom))) {
            throw ValidationException::withMessages([
                'effective_to' => ['The effective to field must be a date after or equal to effective from.'],
            ]);
        }

        if (! empty($validated['payroll_group_id'])) {
            $groupValid = DB::table('payroll_groups')
                ->where('id', (int) $validated['payroll_group_id'])
                ->where('organization_id', $profile->employee?->organization_id)
                ->exists();
            if (! $groupValid) {
                return response()->json(['message' => 'Payroll group does not belong to employee organization.'], 422);
            }
        }

        if (isset($validated['currency'])) {
            $validated['currency'] = strtoupper((string) $validated['currency']);
        }

        if (! empty($validated['bank_account_number']) && ! array_key_exists('bank_account_last4', $validated)) {
            $digits = preg_replace('/\D+/', '', (string) $validated['bank_account_number']) ?: (string) $validated['bank_account_number'];
            $validated['bank_account_last4'] = substr($digits, -4);
        }

        $profile->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Compensation profile updated.',
            'data' => $profile->fresh(['employee', 'payrollGroup']),
        ]);
    }
}
