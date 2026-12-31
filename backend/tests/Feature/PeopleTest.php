<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\SalaryStructure;
use App\Models\User;
use App\Services\WorkCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    private User $worker;

    private User $hr;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->worker = $this->user(RoleKey::Employee);
        $this->hr = $this->user(RoleKey::HrManager);
        $this->employee = $this->employee($this->worker);
        $this->travelTo('2026-09-14 04:45:00'); // Monday 10:30 in Kathmandu
    }

    private function leave(string $from, string $to, string $type = 'Annual leave'): TestResponse
    {
        return $this->as($this->worker)->postJson('/api/v1/leave/requests', ['leave_type_id' => $this->within(fn () => LeaveType::firstWhere('name', $type)->id), 'start_date' => $from, 'end_date' => $to, 'reason' => 'Rest']);
    }

    public function test_employee_codes_are_generated_in_order(): void
    {
        $body = ['first_name' => 'A', 'last_name' => 'B', 'joining_date' => '2026-01-01'];
        $this->as($this->hr)->postJson('/api/v1/employees', $body)->assertCreated()->assertJsonPath('data.employee_code', 'EMP-0001');
        $this->postJson('/api/v1/employees', $body)->assertCreated()->assertJsonPath('data.employee_code', 'EMP-0002');
    }

    public function test_attendance_only_moves_forward(): void
    {
        $this->as($this->worker)->postJson('/api/v1/attendance/check-out')->assertConflict()->assertJsonPath('code', 'not_checked_in');
        $this->postJson('/api/v1/attendance/check-in')->assertCreated()->assertJsonPath('data.late_minutes', 30)->assertJsonPath('data.work_date', '2026-09-14');
        $this->postJson('/api/v1/attendance/check-in')->assertConflict()->assertJsonPath('code', 'already_checked_in');

        $this->travel(9)->hours();
        $this->postJson('/api/v1/attendance/check-out')->assertOk()->assertJsonPath('data.worked_minutes', 480)->assertJsonPath('data.overtime_minutes', 60);
        $this->postJson('/api/v1/attendance/check-in')->assertConflict()->assertJsonPath('code', 'already_recorded');
    }

    public function test_the_work_date_follows_the_organizations_time_zone(): void
    {
        $this->travelTo('2026-09-14 19:00:00'); // already 00:45 on the 15th in Kathmandu
        $this->as($this->worker)->postJson('/api/v1/attendance/check-in')->assertCreated()->assertJsonPath('data.work_date', '2026-09-15');
    }

    public function test_overlapping_leave_is_refused_and_days_off_are_not_counted(): void
    {
        // Friday to Monday, with Saturday off, is three working days.
        $this->leave('2026-09-18', '2026-09-21')->assertCreated()->assertJsonPath('data.days', '3.0');
        $this->leave('2026-09-21', '2026-09-22')->assertConflict()->assertJsonPath('code', 'overlapping_leave');
        $this->leave('2026-09-26', '2026-09-26')->assertUnprocessable()->assertJsonPath('code', 'no_working_days');
    }

    public function test_the_balance_is_checked_again_at_approval(): void
    {
        $first = $this->leave('2026-10-04', '2026-10-15')->assertCreated()->json('data.id'); // 11 days
        $second = $this->leave('2026-11-01', '2026-11-10')->assertCreated()->json('data.id'); // 9 days, 20 in total against 18
        $this->as($this->hr)->postJson("/api/v1/leave/requests/$first/review", ['approve' => true])->assertOk();
        $this->postJson("/api/v1/leave/requests/$second/review", ['approve' => true])->assertUnprocessable()->assertJsonPath('code', 'insufficient_leave');
        $this->as($this->worker)->getJson('/api/v1/leave/balances')->assertJsonPath('data.0.remaining_days', '7.0');
    }

    public function test_cancelling_approved_leave_returns_the_days(): void
    {
        $id = $this->leave('2026-10-04', '2026-10-05')->json('data.id');
        $this->as($this->hr)->postJson("/api/v1/leave/requests/$id/review", ['approve' => true])->assertOk();
        $this->postJson("/api/v1/leave/requests/$id/cancel")->assertForbidden(); // not their leave
        $this->as($this->worker)->postJson("/api/v1/leave/requests/$id/cancel")->assertOk();
        $this->getJson('/api/v1/leave/balances')->assertJsonPath('data.0.remaining_days', '18.0');
    }

    public function test_payroll_goes_from_draft_to_paid_and_then_never_changes(): void
    {
        $this->within(function () {
            SalaryStructure::create(['employee_id' => $this->employee->id, 'basic_salary' => '52000', 'effective_from' => '2024-01-01']);
            // 26 working days in August 2026. Present for 25 of them.
            foreach (app(WorkCalendar::class)->workingDays('2026-08-01', '2026-08-31') as $i => $day) {
                if ($i > 0) {
                    AttendanceRecord::create(['employee_id' => $this->employee->id, 'work_date' => $day, 'check_in_at' => "$day 04:15:00", 'check_out_at' => "$day 12:15:00", 'worked_minutes' => 420]);
                }
            }
        });
        $payroll = $this->as($this->hr)->postJson('/api/v1/payrolls', ['period_start' => '2026-08-01', 'period_end' => '2026-08-31'])->assertCreated()
            ->assertJsonPath('data.net_total', '50000.00')->json('data');
        $this->postJson('/api/v1/payrolls', ['period_start' => '2026-08-15', 'period_end' => '2026-09-10'])->assertConflict()->assertJsonPath('code', 'overlapping_payroll');
        $this->postJson("/api/v1/payrolls/{$payroll['id']}/approve")->assertForbidden();

        $slip = $this->getJson("/api/v1/payrolls/{$payroll['id']}/payslips")->assertJsonPath('data.0.calculation.unpaid_days', 1)->json('data.0.id');
        $this->as($this->worker)->getJson("/api/v1/payslips/$slip")->assertForbidden(); // not approved yet

        $this->as($this->hr)->postJson("/api/v1/payrolls/{$payroll['id']}/submit")->assertOk();
        $this->asRole(RoleKey::OrganizationAdmin)->postJson("/api/v1/payrolls/{$payroll['id']}/approve")->assertOk();
        $this->as($this->worker)->getJson("/api/v1/payslips/$slip")->assertOk()->assertJsonPath('data.net_pay', '50000.00');
        $this->get("/api/v1/payslips/$slip/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->as($this->hr)->postJson("/api/v1/payrolls/{$payroll['id']}/recalculate")->assertConflict();

        $other = $this->user(RoleKey::Employee);
        $this->employee($other);
        $this->as($other)->getJson("/api/v1/payslips/$slip")->assertForbidden();
    }

    public function test_payroll_rules_are_validated_and_locked_once_used(): void
    {
        $rules = fn (array $brackets) => ['name' => 'New', 'effective_from' => '2026-07-17', 'overtime_multiplier' => '1.5', 'deduct_absence' => false, 'tax_brackets' => $brackets];
        $this->as($this->hr)->postJson('/api/v1/payroll-rules', $rules([['up_to' => '100', 'rate' => '1'], ['up_to' => '50', 'rate' => '2'], ['up_to' => null, 'rate' => '3']]))->assertJsonValidationErrors('tax_brackets.1.up_to');
        $this->postJson('/api/v1/payroll-rules', $rules([['up_to' => '100', 'rate' => '1']]))->assertJsonValidationErrors('tax_brackets.0.up_to');
        $id = $this->postJson('/api/v1/payroll-rules', $rules([['up_to' => null, 'rate' => '10']]))->assertCreated()->json('data.id');

        $this->within(fn () => SalaryStructure::create(['employee_id' => $this->employee->id, 'basic_salary' => '10000', 'effective_from' => '2024-01-01']));
        $this->postJson('/api/v1/payrolls', ['period_start' => '2026-08-01', 'period_end' => '2026-08-31'])->assertCreated()->assertJsonPath('data.tax_total', '1000.00');
        $this->putJson("/api/v1/payroll-rules/$id", $rules([['up_to' => null, 'rate' => '99']]))->assertConflict()->assertJsonPath('code', 'rules_in_use');
    }

    public function test_documents_are_private_and_checked(): void
    {
        Storage::fake('local');
        $upload = fn (UploadedFile $file) => $this->as($this->hr)->post("/api/v1/employees/{$this->employee->id}/documents", ['name' => 'Contract', 'file' => $file]);
        $upload(UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'))->assertUnprocessable();
        $disguised = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($disguised, '<?php echo 1;');
        $upload(new UploadedFile($disguised, 'contract.pdf', 'application/pdf', null, true))->assertUnprocessable(); // judged by content, not name
        $id = $upload(UploadedFile::fake()->image('scan.png'))->assertCreated()->json('data.id');
        $this->get("/api/v1/employees/{$this->employee->id}/documents/$id")->assertOk();
        $this->as($this->worker)->get("/api/v1/employees/{$this->employee->id}/documents/$id")->assertForbidden();
    }
}
