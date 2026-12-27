<?php

namespace App\Policies;

use App\Models\PayrollRun;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAccess;

class PayrollRunPolicy
{
    use ChecksTenantAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('payroll.view');
    }

    public function view(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission(['payroll.view', 'reports.payroll', 'payroll.finalize'])
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('payroll.manage');
    }

    public function compute(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.manage')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function review(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.manage')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function approve(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.approve')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function reopen(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission(['payroll.manage', 'payroll.approve'])
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function finalize(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.finalize')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function markPaid(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.finalize')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function void(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission('payroll.finalize')
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function distributePayslips(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission(['payroll.finalize', 'payroll.manage'])
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }

    public function export(User $user, PayrollRun $payrollRun): bool
    {
        return $user->hasPermission(['payroll.view', 'payroll.finalize', 'reports.payroll'])
            && $this->canAccessOrganization($user, $payrollRun->organization_id);
    }
}
