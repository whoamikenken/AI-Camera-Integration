<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PayrollAdjustment;
use App\Traits\ResolvesTenantOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollAdjustmentController extends Controller
{
    use ResolvesTenantOrganization;

    public function index(Request $request): JsonResponse
    {
        $query = PayrollAdjustment::with([
            'employee:id,organization_id,employee_code,first_name,last_name',
            'sourceRun:id,run_code',
            'targetRun:id,run_code',
            'creator:id,name',
        ]);

        $this->scopeQueryToTenant($query, $request);

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $perPage = (int) $request->query('per_page', 30);

        return response()->json($query->orderByDesc('id')->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'source_payroll_run_id' => ['nullable', 'integer', 'exists:payroll_runs,id'],
            'target_payroll_run_id' => ['nullable', 'integer', 'exists:payroll_runs,id'],
            'adjustment_type' => ['required', 'in:earning,deduction'],
            'code' => ['required', 'string', 'max:64'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'is_taxable' => ['nullable', 'boolean'],
            'reference_date' => ['nullable', 'date'],
        ]);

        $employee = Employee::findOrFail((int) $validated['employee_id']);
        if (! $this->canAccessTenantOrg($request, $employee->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to employee outside your organization.'], 403);
        }

        $adj = PayrollAdjustment::create([
            'organization_id' => $employee->organization_id,
            'employee_id' => $employee->id,
            'source_payroll_run_id' => $validated['source_payroll_run_id'] ?? null,
            'target_payroll_run_id' => $validated['target_payroll_run_id'] ?? null,
            'adjustment_type' => $validated['adjustment_type'],
            'code' => strtoupper(trim($validated['code'])),
            'description' => trim($validated['description']),
            'amount' => (float) $validated['amount'],
            'is_taxable' => $validated['is_taxable'] ?? true,
            'reference_date' => $validated['reference_date'] ?? null,
            'status' => 'pending',
            'created_by' => $request->user()?->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Payroll adjustment created.',
            'data' => $adj->load('employee'),
        ], 201);
    }

    public function void(Request $request, int $id): JsonResponse
    {
        $adj = PayrollAdjustment::findOrFail($id);
        if (! $this->canAccessTenantOrg($request, $adj->organization_id)) {
            return response()->json(['message' => 'Unauthorized access to adjustment outside your organization.'], 403);
        }

        if ($adj->status !== 'pending') {
            return response()->json([
                'message' => "Only pending adjustments can be voided (current: {$adj->status}).",
            ], 422);
        }

        $adj->update(['status' => 'voided']);

        return response()->json([
            'success' => true,
            'message' => 'Payroll adjustment voided.',
            'data' => $adj->fresh(),
        ]);
    }
}
