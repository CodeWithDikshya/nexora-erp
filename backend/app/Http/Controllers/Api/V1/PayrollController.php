<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PayrollStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\GeneratePayrollRequest;
use App\Http\Resources\PayrollResource;
use App\Http\Resources\PayslipResource;
use App\Models\Payroll;
use App\Models\Payslip;
use App\Services\PayrollService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PayrollController extends Controller
{
    public function __construct(private readonly PayrollService $payrolls, private readonly Tenant $tenant) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PayrollResource::collection(ListQuery::paginate(Payroll::with('creator'), $request, search: ['number'], sort: ['period_start', 'net_total', 'number'], filter: ['status'], default: '-period_start'));
    }

    public function store(GeneratePayrollRequest $request): JsonResponse
    {
        return $this->show($this->payrolls->generate($request->validated('period_start'), $request->validated('period_end'), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function show(Payroll $payroll): PayrollResource
    {
        return PayrollResource::make($payroll->load('creator', 'approver', 'ruleSet'));
    }

    public function payslips(Request $request, Payroll $payroll): AnonymousResourceCollection
    {
        return PayslipResource::collection(ListQuery::paginate($payroll->payslips()->with('employee')->getQuery(), $request,
            search: ['employee.first_name', 'employee.last_name', 'employee.employee_code'], sort: ['net_pay', 'gross_pay'], default: 'id'));
    }

    public function recalculate(Payroll $payroll): PayrollResource
    {
        return $this->show($this->payrolls->recalculate($payroll));
    }

    public function submit(Payroll $payroll): PayrollResource
    {
        return $this->show($this->payrolls->submit($payroll));
    }

    public function sendBack(Payroll $payroll): PayrollResource
    {
        return $this->show($this->payrolls->sendBack($payroll));
    }

    public function approve(Request $request, Payroll $payroll): PayrollResource
    {
        return $this->show($this->payrolls->approve($payroll, $request->user()));
    }

    public function markPaid(Payroll $payroll): PayrollResource
    {
        return $this->show($this->payrolls->markPaid($payroll));
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        $query = Payslip::with('payroll')->where('employee_id', $this->tenant->employee()?->id ?? 0)
            ->whereHas('payroll', fn ($q) => $q->whereIn('status', [PayrollStatus::Approved, PayrollStatus::Paid]));

        return PayslipResource::collection(ListQuery::paginate($query, $request));
    }

    public function payslip(Payslip $payslip): PayslipResource
    {
        $this->authorize('view', $payslip->load('employee', 'items', 'payroll'));

        return PayslipResource::make($payslip);
    }

    public function payslipPdf(Payslip $payslip): Response
    {
        $this->authorize('view', $payslip->load('employee.department', 'employee.designation', 'items', 'payroll'));

        return Pdf::loadView('pdf.payslip', ['payslip' => $payslip, 'organization' => $this->tenant->organization()])
            ->setPaper('a4')->download("payslip-{$payslip->payroll->number}-{$payslip->employee->employee_code}.pdf");
    }
}
