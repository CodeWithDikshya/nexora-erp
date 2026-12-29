<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Tenant;

class LeaveRequestPolicy
{
    public function __construct(private readonly Tenant $tenant) {}

    public function cancel(User $user, LeaveRequest $leaveRequest): bool
    {
        return $leaveRequest->employee_id === $this->tenant->employee()?->id;
    }
}
