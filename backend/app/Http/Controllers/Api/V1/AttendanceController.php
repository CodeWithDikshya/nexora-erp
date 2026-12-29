<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EmployeeStatus;
use App\Enums\LeaveStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AttendanceCorrectionRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\AttendanceService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance, private readonly Tenant $tenant) {}

    public function status(): JsonResponse
    {
        $employee = $this->employee();
        $open = $this->attendance->open($employee);
        $today = AttendanceRecord::where('employee_id', $employee->id)->whereDate('work_date', $this->tenant->today())->first();
        $record = $open ?? $today;

        return response()->json(['data' => [
            'state' => $open ? 'checked_in' : ($today ? 'done' : 'not_checked_in'),
            'record' => $record ? AttendanceResource::make($record) : null,
        ]]);
    }

    public function checkIn(): JsonResponse
    {
        return AttendanceResource::make($this->attendance->checkIn($this->employee()))->response()->setStatusCode(201);
    }

    public function checkOut(): AttendanceResource
    {
        return AttendanceResource::make($this->attendance->checkOut($this->employee()));
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return AttendanceResource::collection(ListQuery::paginate(AttendanceRecord::where('employee_id', $this->employee()->id), $request, sort: ['work_date'], default: '-work_date', dateColumn: 'work_date'));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return AttendanceResource::collection(ListQuery::paginate(AttendanceRecord::with('employee'), $request,
            search: ['employee.first_name', 'employee.last_name', 'employee.employee_code'], sort: ['work_date', 'late_minutes', 'worked_minutes'],
            filter: ['employee_id'], default: '-work_date', dateColumn: 'work_date'));
    }

    /** Every active employee on one day, including those with no record. */
    public function daily(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? $this->tenant->today();
        $records = AttendanceRecord::whereDate('work_date', $date)->get()->keyBy('employee_id');
        $leave = LeaveRequest::where('status', LeaveStatus::Approved)->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->pluck('employee_id')->flip();

        $rows = Employee::with('department')->where('status', '!=', EmployeeStatus::Left)->whereDate('joining_date', '<=', $date)->orderBy('employee_code')->get()
            ->map(function (Employee $e) use ($records, $leave) {
                $record = $records->get($e->id);

                return [
                    'employee_id' => $e->id, 'employee_code' => $e->employee_code, 'name' => $e->full_name, 'department' => $e->department?->name,
                    'state' => $record ? ($record->late_minutes > 0 ? 'late' : 'present') : ($leave->has($e->id) ? 'on_leave' : 'absent'),
                    'check_in_at' => $record?->check_in_at, 'check_out_at' => $record?->check_out_at,
                    'late_minutes' => $record?->late_minutes ?? 0, 'worked_minutes' => $record?->worked_minutes ?? 0, 'corrected' => $record?->corrected_by !== null,
                ];
            });

        return response()->json(['data' => ['date' => $date, 'summary' => $rows->countBy('state'), 'rows' => $rows]]);
    }

    public function correct(AttendanceCorrectionRequest $request): AttendanceResource
    {
        return AttendanceResource::make($this->attendance->correct($request->validated(), $request->user())->load('employee'));
    }

    private function employee(): Employee
    {
        return $this->tenant->employee() ?? throw new BusinessRuleException('Your login is not linked to an employee record.', 'no_employee', 403);
    }
}
