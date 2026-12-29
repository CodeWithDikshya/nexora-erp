<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    /** A shift may run past midnight, but a check-in older than this was forgotten. */
    private const MAX_SHIFT_HOURS = 16;

    public function __construct(private readonly Tenant $tenant, private readonly AuditLogger $audit) {}

    public function checkIn(Employee $employee): AttendanceRecord
    {
        return DB::transaction(function () use ($employee) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            if ($employee->status !== EmployeeStatus::Active) {
                throw new BusinessRuleException('Only active employees can check in.', 'employee_not_active');
            }
            if ($this->open($employee)) {
                throw new BusinessRuleException('You are already checked in.', 'already_checked_in');
            }
            $today = $this->tenant->today();
            if (AttendanceRecord::where('employee_id', $employee->id)->whereDate('work_date', $today)->exists()) {
                throw new BusinessRuleException('Your attendance for today is already complete.', 'already_recorded');
            }

            return $this->fill(new AttendanceRecord(['employee_id' => $employee->id, 'work_date' => $today]), CarbonImmutable::now(), null);
        });
    }

    public function checkOut(Employee $employee): AttendanceRecord
    {
        return DB::transaction(function () use ($employee) {
            Employee::lockForUpdate()->findOrFail($employee->id);
            $record = $this->open($employee) ?? throw new BusinessRuleException('You are not checked in.', 'not_checked_in');

            return $this->fill($record, CarbonImmutable::instance($record->check_in_at), CarbonImmutable::now());
        });
    }

    /**
     * HR enters or corrects a day. Times are given in the organization's time zone.
     *
     * @param  array{employee_id: int, work_date: string, check_in: string, check_out?: ?string, note: string}  $data
     */
    public function correct(array $data, User $user): AttendanceRecord
    {
        return DB::transaction(function () use ($data, $user) {
            $zone = $this->tenant->organization()->timezone;
            $in = CarbonImmutable::parse("{$data['work_date']} {$data['check_in']}", $zone);
            $out = empty($data['check_out']) ? null : CarbonImmutable::parse("{$data['work_date']} {$data['check_out']}", $zone);
            if ($out && $out->lte($in)) {
                $out = $out->addDay();
            }
            if ($in->isFuture() || $out?->isFuture()) {
                throw new BusinessRuleException('Attendance cannot be recorded for a future time.', 'future_time', 422);
            }

            $record = AttendanceRecord::where('employee_id', $data['employee_id'])->whereDate('work_date', $data['work_date'])->lockForUpdate()->first()
                ?? new AttendanceRecord(['employee_id' => $data['employee_id'], 'work_date' => $data['work_date']]);
            $before = $record->only(['check_in_at', 'check_out_at']);
            $record->fill(['note' => $data['note'], 'corrected_by' => $user->id]);
            $this->fill($record, $in, $out);
            $this->audit->record('attendance.corrected', $record, [
                'employee' => $record->employee->full_name, 'before' => $before, 'after' => $record->only(['check_in_at', 'check_out_at']), 'note' => $data['note'],
            ]);

            return $record;
        });
    }

    public function open(Employee $employee): ?AttendanceRecord
    {
        return AttendanceRecord::where('employee_id', $employee->id)->whereNull('check_out_at')
            ->where('check_in_at', '>=', now()->subHours(self::MAX_SHIFT_HOURS))->latest('check_in_at')->first();
    }

    private function fill(AttendanceRecord $record, CarbonImmutable $in, ?CarbonImmutable $out): AttendanceRecord
    {
        $schedule = WorkSchedule::firstOrFail();
        $zone = $this->tenant->organization()->timezone;
        $day = $record->work_date->toDateString();
        $start = CarbonImmutable::parse("$day {$schedule->start_time}", $zone);
        $end = CarbonImmutable::parse("$day {$schedule->end_time}", $zone);
        if ($end->lte($start)) {
            $end = $end->addDay();
        }
        $standard = (int) $start->diffInMinutes($end) - $schedule->break_minutes;

        $late = max(0, (int) floor($start->diffInMinutes($in)));
        $worked = $out ? (int) floor($in->diffInMinutes($out)) : 0;
        if ($worked > 300) {
            $worked -= $schedule->break_minutes; // the break only applies to longer shifts
        }

        $record->fill([
            'check_in_at' => $in->utc(),
            'check_out_at' => $out?->utc(),
            'late_minutes' => $late > $schedule->grace_minutes ? $late : 0,
            'worked_minutes' => $worked,
            'overtime_minutes' => max(0, $worked - $standard),
        ])->save();

        return $record;
    }
}
