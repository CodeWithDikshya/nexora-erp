<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewRequest;
use App\Http\Requests\StoreLeaveRequest;
use App\Http\Resources\LeaveRequestResource;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\LeaveService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LeaveController extends Controller
{
    public function __construct(private readonly LeaveService $leave, private readonly Tenant $tenant) {}

    public function balances(): JsonResponse
    {
        return $this->balancesFor($this->employee());
    }

    public function employeeBalances(Employee $employee): JsonResponse
    {
        return $this->balancesFor($employee);
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return LeaveRequestResource::collection(ListQuery::paginate(LeaveRequest::with('leaveType', 'reviewer')->where('employee_id', $this->employee()->id), $request, sort: ['start_date'], filter: ['status']));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return LeaveRequestResource::collection(ListQuery::paginate(LeaveRequest::with('employee', 'leaveType', 'reviewer'), $request,
            search: ['employee.first_name', 'employee.last_name', 'employee.employee_code'], sort: ['start_date', 'days'],
            filter: ['status', 'employee_id', 'leave_type_id'], dateColumn: 'start_date'));
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        return LeaveRequestResource::make($this->leave->request($this->employee(), $request->validated())->load('leaveType'))->response()->setStatusCode(201);
    }

    public function review(ReviewRequest $request, LeaveRequest $leaveRequest): LeaveRequestResource
    {
        return LeaveRequestResource::make($this->leave->review($leaveRequest, $request->boolean('approve'), $request->validated('note'), $request->user()));
    }

    public function cancel(LeaveRequest $leaveRequest): LeaveRequestResource
    {
        $this->authorize('cancel', $leaveRequest);

        return LeaveRequestResource::make($this->leave->cancel($leaveRequest, $this->tenant->today()));
    }

    private function balancesFor(Employee $employee): JsonResponse
    {
        return response()->json(['data' => $this->leave->balances($employee, $this->tenant->now()->year)->map(fn ($b) => [
            'leave_type_id' => $b->leave_type_id, 'name' => $b->leaveType->name, 'is_paid' => $b->leaveType->is_paid,
            'entitled_days' => $b->entitled_days, 'used_days' => $b->used_days, 'remaining_days' => number_format($b->entitled_days - $b->used_days, 1, '.', ''),
        ])]);
    }

    private function employee(): Employee
    {
        return $this->tenant->employee() ?? throw new BusinessRuleException('Your login is not linked to an employee record.', 'no_employee', 403);
    }
}
