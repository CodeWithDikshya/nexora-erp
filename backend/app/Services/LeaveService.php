<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\LeaveStatus;
use App\Events\LeaveRequested;
use App\Events\LeaveReviewed;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\Money;
use App\Support\Status;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeaveService
{
    public function __construct(private readonly WorkCalendar $calendar, private readonly AuditLogger $audit) {}

    /** @param array{leave_type_id: int, start_date: string, end_date: string, reason: string} $data */
    public function request(Employee $employee, array $data): LeaveRequest
    {
        return DB::transaction(function () use ($employee, $data) {
            // Locking the employee makes two overlapping requests queue up instead of both passing the check.
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            if (! in_array($employee->status, [EmployeeStatus::Active, EmployeeStatus::OnLeave], true)) {
                throw new BusinessRuleException('Only current employees can request leave.', 'employee_not_active');
            }

            $overlaps = LeaveRequest::where('employee_id', $employee->id)
                ->whereIn('status', [LeaveStatus::Pending, LeaveStatus::Approved])
                ->whereDate('start_date', '<=', $data['end_date'])->whereDate('end_date', '>=', $data['start_date'])->exists();
            if ($overlaps) {
                throw new BusinessRuleException('You already have leave requested for some of these dates.', 'overlapping_leave');
            }

            $days = count($this->calendar->workingDays($data['start_date'], $data['end_date']));
            if ($days === 0) {
                throw new BusinessRuleException('These dates have no working days in them.', 'no_working_days', 422);
            }

            $type = LeaveType::findOrFail($data['leave_type_id']);
            $this->assertBalance($this->balance($employee, $type, (int) substr($data['start_date'], 0, 4)), $type, $days);

            $request = LeaveRequest::create([...$data, 'employee_id' => $employee->id, 'days' => $days]);
            LeaveRequested::dispatch($request);

            return $request->refresh();
        });
    }

    public function review(LeaveRequest $request, bool $approve, ?string $note, User $user): LeaveRequest
    {
        return DB::transaction(function () use ($request, $approve, $note, $user) {
            Employee::lockForUpdate()->findOrFail($request->employee_id);
            $request = LeaveRequest::with('employee', 'leaveType')->lockForUpdate()->findOrFail($request->id);
            Status::require($request, 'review this request', LeaveStatus::Pending);
            if ($request->employee->user_id === $user->id) {
                throw new BusinessRuleException('Someone else must review your own leave.', 'self_approval', 403);
            }
            if ($approve) {
                $balance = $this->balance($request->employee, $request->leaveType, $request->start_date->year);
                $this->assertBalance($balance, $request->leaveType, $request->days);
                $balance->update(['used_days' => (string) Money::of($balance->used_days)->plus($request->days)]);
            }
            $request->update(['status' => $approve ? LeaveStatus::Approved : LeaveStatus::Rejected, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
            $this->audit->record("leave.{$request->status->value}", $request, ['employee' => $request->employee->full_name, 'days' => $request->days]);
            LeaveReviewed::dispatch($request);

            return $request;
        });
    }

    /** Employees can withdraw a pending request, or approved leave that has not started. */
    public function cancel(LeaveRequest $request, string $today): LeaveRequest
    {
        return DB::transaction(function () use ($request, $today) {
            Employee::lockForUpdate()->findOrFail($request->employee_id);
            $request = LeaveRequest::with('employee', 'leaveType')->lockForUpdate()->findOrFail($request->id);
            Status::require($request, 'cancel this request', LeaveStatus::Pending, LeaveStatus::Approved);
            if ($request->status === LeaveStatus::Approved) {
                if ($request->start_date->toDateString() <= $today) {
                    throw new BusinessRuleException('Leave that has already started cannot be cancelled.', 'leave_started');
                }
                $balance = $this->balance($request->employee, $request->leaveType, $request->start_date->year);
                $balance->update(['used_days' => (string) Money::of($balance->used_days)->minus($request->days)]);
            }
            $request->update(['status' => LeaveStatus::Cancelled]);

            return $request;
        });
    }

    /** @return Collection<int, LeaveBalance> */
    public function balances(Employee $employee, int $year): Collection
    {
        return LeaveType::where('is_active', true)->orderBy('name')->get()
            ->map(fn (LeaveType $type) => $this->balance($employee, $type, $year)->setRelation('leaveType', $type));
    }

    private function balance(Employee $employee, LeaveType $type, int $year): LeaveBalance
    {
        return LeaveBalance::firstOrCreate(
            ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year],
            ['entitled_days' => $type->days_per_year, 'used_days' => 0],
        );
    }

    private function assertBalance(LeaveBalance $balance, LeaveType $type, int|string $days): void
    {
        $left = Money::of($balance->entitled_days)->minus($balance->used_days);
        if ($type->is_paid && $left->isLessThan($days)) {
            throw new BusinessRuleException("Not enough {$type->name} left: {$left->strippedOfTrailingZeros()} day(s) available.", 'insufficient_leave', 422);
        }
    }
}
