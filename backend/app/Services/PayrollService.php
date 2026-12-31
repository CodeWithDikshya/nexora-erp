<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\PayrollStatus as S;
use App\Events\PayrollStatusChanged;
use App\Exceptions\BusinessRuleException;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\PayrollRuleSet;
use App\Models\Payslip;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Money;
use App\Support\Status;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PayrollService
{
    public function __construct(
        private readonly PayslipCalculator $calculator,
        private readonly WorkCalendar $calendar,
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly ApprovalGuard $approvals,
    ) {}

    public function generate(string $start, string $end, User $user): Payroll
    {
        return DB::transaction(function () use ($start, $end, $user) {
            // The rule set row doubles as the lock that stops two runs for the same period.
            $rules = PayrollRuleSet::whereDate('effective_from', '<=', $end)->orderByDesc('effective_from')->lockForUpdate()->first()
                ?? throw new BusinessRuleException('Add payroll rules that apply to this period first.', 'no_rule_set', 422);
            if (Payroll::whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)->exists()) {
                throw new BusinessRuleException('A payroll already covers some of these dates.', 'overlapping_payroll');
            }

            $payroll = Payroll::create([
                'number' => $this->numbers->document('PR'), 'period_start' => $start, 'period_end' => $end,
                'payroll_rule_set_id' => $rules->id, 'created_by' => $user->id,
            ]);
            $this->calculate($payroll, $rules);
            $this->audit->record('payroll.generated', $payroll, ['employees' => $payroll->employee_count, 'net_total' => $payroll->net_total]);

            return $payroll;
        });
    }

    /** Rebuild a draft after a salary, attendance or rule correction. */
    public function recalculate(Payroll $payroll): Payroll
    {
        return DB::transaction(function () use ($payroll) {
            $payroll = $this->lock($payroll);
            Status::require($payroll, 'recalculate this payroll', S::Draft);
            $rules = PayrollRuleSet::whereDate('effective_from', '<=', $payroll->period_end)->orderByDesc('effective_from')->firstOrFail();
            $payroll->payslips()->delete();
            $payroll->update(['payroll_rule_set_id' => $rules->id]);
            $this->calculate($payroll, $rules);
            $this->audit->record('payroll.recalculated', $payroll, ['net_total' => $payroll->net_total]);

            return $payroll;
        });
    }

    public function submit(Payroll $payroll): Payroll
    {
        return $this->transition($payroll, 'submit this payroll', S::Draft, S::Submitted);
    }

    public function sendBack(Payroll $payroll): Payroll
    {
        return $this->transition($payroll, 'send back this payroll', S::Submitted, S::Draft, action: 'payroll.sent_back');
    }

    public function approve(Payroll $payroll, User $user): Payroll
    {
        return $this->transition($payroll, 'approve this payroll', S::Submitted, S::Approved, $user);
    }

    public function markPaid(Payroll $payroll): Payroll
    {
        return $this->transition($payroll, 'mark this payroll as paid', S::Approved, S::Paid);
    }

    private function transition(Payroll $payroll, string $label, S $from, S $to, ?User $approver = null, ?string $action = null): Payroll
    {
        return DB::transaction(function () use ($payroll, $label, $from, $to, $approver, $action) {
            $payroll = $this->lock($payroll);
            Status::require($payroll, $label, $from);
            $self = $approver && $this->approvals->check($payroll, $approver);
            $payroll->update([
                'status' => $to,
                ...($approver ? ['approved_by' => $approver->id, 'approved_at' => now()] : []),
                ...($to === S::Paid ? ['paid_at' => now()] : []),
            ]);
            $this->audit->record($action ?? "payroll.{$to->value}", $payroll, ['net_total' => $payroll->net_total, ...($self ? ['self_approved' => true] : [])]);
            PayrollStatusChanged::dispatch($payroll);

            return $payroll;
        });
    }

    private function lock(Payroll $payroll): Payroll
    {
        return Payroll::lockForUpdate()->findOrFail($payroll->id);
    }

    private function calculate(Payroll $payroll, PayrollRuleSet $rules): void
    {
        $start = $payroll->period_start->toDateString();
        $end = $payroll->period_end->toDateString();
        $schedule = WorkSchedule::firstOrFail();
        $standard = (int) CarbonImmutable::parse($schedule->start_time)->diffInMinutes(CarbonImmutable::parse($schedule->end_time));
        $standard = ($standard <= 0 ? $standard + 1440 : $standard) - $schedule->break_minutes;
        $workingDays = $this->calendar->workingDays($start, $end);

        // Everything is loaded up front, so the number of queries does not grow with headcount.
        $employees = Employee::whereDate('joining_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('left_on')->orWhereDate('left_on', '>=', $start))->orderBy('id')->get();
        $ids = $employees->modelKeys();
        $structures = SalaryStructure::with('items.component')->whereIn('employee_id', $ids)->whereDate('effective_from', '<=', $end)
            ->orderByDesc('effective_from')->get()->groupBy('employee_id');
        $attendance = AttendanceRecord::whereIn('employee_id', $ids)->whereBetween('work_date', [$start, $end])->get()->groupBy('employee_id');
        $leave = LeaveRequest::with('leaveType')->whereIn('employee_id', $ids)->where('status', LeaveStatus::Approved)
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->get()->groupBy('employee_id');

        $slips = [];
        foreach ($employees as $employee) {
            $structure = $structures->get($employee->id)?->first();
            if (! $structure) {
                continue; // no salary set up, so nothing to pay
            }
            $present = $attendance->get($employee->id, collect())->keyBy(fn ($r) => $r->work_date->toDateString());
            $unpaid = 0;
            foreach ($workingDays as $day) {
                $employed = $day >= $employee->joining_date->toDateString() && (! $employee->left_on || $day <= $employee->left_on->toDateString());
                $request = $leave->get($employee->id, collect())->first(fn ($l) => $l->start_date->toDateString() <= $day && $l->end_date->toDateString() >= $day);
                $unpaid += match (true) {
                    ! $employed => 1,
                    $request !== null => $request->leaveType->is_paid ? 0 : 1,
                    $rules->deduct_absence => $present->has($day) ? 0 : 1,
                    default => 0,
                };
            }

            $result = $this->calculator->calculate($structure, [
                'working_days' => count($workingDays), 'unpaid_days' => $unpaid,
                'overtime_minutes' => (int) $present->sum('overtime_minutes'), 'standard_minutes' => $standard,
            ], $rules);
            if (Money::of($result['net_pay'])->isNegative()) {
                throw new BusinessRuleException("Deductions for {$employee->full_name} are larger than their pay. Correct the salary first.", 'negative_pay', 422);
            }

            $slip = Payslip::create([
                'payroll_id' => $payroll->id, 'employee_id' => $employee->id, 'basic_salary' => $structure->basic_salary,
                ...collect($result)->except('items')->all(),
            ]);
            $slip->items()->createMany($result['items']);
            $slips[] = $result;
        }

        if ($slips === []) {
            throw new BusinessRuleException('No employee has a salary set up for this period.', 'no_salaries', 422);
        }

        $payroll->update([
            'employee_count' => count($slips),
            'gross_total' => Money::sum(array_column($slips, 'gross_pay')),
            'deduction_total' => Money::sum(array_column($slips, 'total_deductions')),
            'tax_total' => Money::sum(array_column($slips, 'tax')),
            'net_total' => Money::sum(array_column($slips, 'net_pay')),
        ]);
    }
}
