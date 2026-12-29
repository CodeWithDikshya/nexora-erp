<?php

namespace App\Policies;

use App\Enums\PayrollStatus;
use App\Enums\Permission;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Tenant;

class PayslipPolicy
{
    public function __construct(private readonly Tenant $tenant) {}

    /** Payroll staff see every payslip. Everyone else sees their own, once it is approved. */
    public function view(User $user, Payslip $payslip): bool
    {
        if ($this->tenant->can(Permission::PayrollPrepare) || $this->tenant->can(Permission::PayrollApprove)) {
            return true;
        }

        return $payslip->employee_id === $this->tenant->employee()?->id
            && in_array($payslip->payroll->status, [PayrollStatus::Approved, PayrollStatus::Paid], true);
    }
}
