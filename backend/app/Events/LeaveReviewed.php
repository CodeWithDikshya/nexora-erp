<?php

namespace App\Events;

use App\Models\LeaveRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class LeaveReviewed implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly LeaveRequest $leaveRequest) {}
}
