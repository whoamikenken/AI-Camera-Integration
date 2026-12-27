<?php

namespace App\Policies;

use App\Models\Payslip;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAccess;

class PayslipPolicy
{
    use ChecksTenantAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasRole(['super-admin', 'admin'])
            || $user->hasPermission(['payroll.view', 'payslips.view_own']);
    }

    public function view(User $user, Payslip $payslip): bool
    {
        if ($user->hasRole(['super-admin', 'admin']) || $user->hasPermission('payroll.view')) {
            return $this->canAccessOrganization($user, $payslip->employee?->organization_id);
        }

        $userEmpId = $user->employee?->id;

        return $userEmpId !== null && (int) $payslip->employee_id === (int) $userEmpId;
    }

    public function download(User $user, Payslip $payslip): bool
    {
        return $this->view($user, $payslip);
    }
}
