<?php

namespace App\Http\Requests;

use App\Traits\ResolvesTenantOrganization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayrollRunRequest extends FormRequest
{
    use ResolvesTenantOrganization;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $orgId = $this->resolveTenantOrganizationId($this) ?? (int) ($this->user()?->organization_id ?? 0);

        return [
            'payroll_policy_id' => [
                'nullable',
                'integer',
                Rule::exists('payroll_policies', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'payroll_group_id' => [
                'nullable',
                'integer',
                Rule::exists('payroll_groups', 'id')->where(fn ($q) => $q->where('organization_id', $orgId)),
            ],
            'cycle_type' => ['nullable', 'in:monthly,bi-monthly,transition'],
            'period_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'cutoff_sequence' => ['nullable', 'integer', 'in:0,1,2,9'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date', 'after_or_equal:period_start'],
            'pay_date' => ['nullable', 'date'],
        ];
    }
}
