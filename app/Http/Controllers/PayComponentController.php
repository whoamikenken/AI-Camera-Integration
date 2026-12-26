<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeePayComponent;
use App\Models\PayComponent;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayComponentController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = PayComponent::query();
        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }
        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderBy('category')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->resolveTenantOrganizationId($request) ?? (int) ($request->user()?->organization_id ?? 0);
        if (! $orgId) {
            return response()->json(['message' => 'Organization context is required.'], 422);
        }

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('pay_components', 'code')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'name' => ['required', 'string', 'max:128'],
            'category' => ['required', 'in:earning_allowance,earning_bonus,deduction_statutory,deduction_loan,deduction_other'],
            'calculation_type' => ['nullable', 'in:fixed,percentage_of_basic,per_worked_day,per_worked_hour'],
            'default_amount' => ['nullable', 'numeric', 'min:0'],
            'is_taxable' => ['nullable', 'boolean'],
            'bimonthly_split_rule' => ['nullable', 'in:split_50_50,cutoff_1_only,cutoff_2_only,full_each_cutoff'],
            'prorate_on_absence' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $component = PayComponent::create([
            'organization_id' => $orgId,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'calculation_type' => $validated['calculation_type'] ?? 'fixed',
            'default_amount' => (float) ($validated['default_amount'] ?? 0.00),
            'is_taxable' => $validated['is_taxable'] ?? true,
            'bimonthly_split_rule' => $validated['bimonthly_split_rule'] ?? 'split_50_50',
            'prorate_on_absence' => $validated['prorate_on_absence'] ?? false,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pay component created.',
            'data' => $component,
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $component = PayComponent::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $component->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to pay component outside your organization.'], 403);
        }

        return response()->json(['success' => true, 'data' => $component]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $component = PayComponent::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $component->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to pay component outside your organization.'], 403);
        }

        $validated = $request->validate([
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:64',
                Rule::unique('pay_components', 'code')
                    ->where(fn ($q) => $q->where('organization_id', $component->organization_id))
                    ->ignore($component->id),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:128'],
            'category' => ['sometimes', 'required', 'in:earning_allowance,earning_bonus,deduction_statutory,deduction_loan,deduction_other'],
            'calculation_type' => ['sometimes', 'in:fixed,percentage_of_basic,per_worked_day,per_worked_hour'],
            'default_amount' => ['sometimes', 'numeric', 'min:0'],
            'is_taxable' => ['sometimes', 'boolean'],
            'bimonthly_split_rule' => ['sometimes', 'in:split_50_50,cutoff_1_only,cutoff_2_only,full_each_cutoff'],
            'prorate_on_absence' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['code'])) {
            $validated['code'] = strtoupper(trim($validated['code']));
        }

        $component->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Pay component updated.',
            'data' => $component->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $component = PayComponent::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $component->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to pay component outside your organization.'], 403);
        }

        $component->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pay component deleted.',
        ]);
    }

    public function listEmployeeAssignments(Request $request): JsonResponse
    {
        $query = EmployeePayComponent::with([
            'employee:id,organization_id,employee_code,first_name,last_name',
            'payComponent:id,code,name,category,calculation_type,bimonthly_split_rule,is_taxable',
        ]);

        $this->scopeRelationToTenant($query, $request);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('is_active')->orderBy('priority')->get(),
        ]);
    }

    public function assignEmployee(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'pay_component_id' => ['required', 'integer', 'exists:pay_components,id'],
            'amount_or_rate' => ['required', 'numeric', 'min:0'],
            'remaining_balance' => ['nullable', 'numeric', 'min:0'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $employee = Employee::findOrFail((int) $validated['employee_id']);
        $component = PayComponent::findOrFail((int) $validated['pay_component_id']);

        if (! $this->canAccessTenantOrg($request, $employee->organization_id) || (int) $employee->organization_id !== (int) $component->organization_id) {
            return response()->json(['message' => 'Employee and pay component must belong to your organization.'], 403);
        }

        $assignment = EmployeePayComponent::create([
            'employee_id' => $employee->id,
            'pay_component_id' => $component->id,
            'amount_or_rate' => (float) $validated['amount_or_rate'],
            'remaining_balance' => $validated['remaining_balance'] ?? null,
            'priority' => (int) ($validated['priority'] ?? 100),
            'effective_from' => $validated['effective_from'],
            'effective_to' => $validated['effective_to'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pay component assigned to employee.',
            'data' => $assignment->load(['employee', 'payComponent']),
        ], 201);
    }

    public function removeEmployeeAssignment(Request $request, int $id): JsonResponse
    {
        $assignment = EmployeePayComponent::with('employee')->findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $assignment->employee?->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee pay component outside your organization.'], 403);
        }

        $assignment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Employee pay component removed.',
        ]);
    }
}
