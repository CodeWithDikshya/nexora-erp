@extends('pdf.layout')
@use('App\Support\Money')
@section('title', 'Payslip')
@section('content')
@php($calc = $payslip->calculation)
<table class="top"><tr>
    <td><h1>{{ $organization->name }}</h1><div class="muted">{{ $organization->address }}</div></td>
    <td class="right"><h1>Payslip</h1><div>{{ $payslip->payroll->period_start->format('j M') }} to {{ $payslip->payroll->period_end->format('j M Y') }}</div></td>
</tr><tr>
    <td><strong>{{ $payslip->employee->full_name }}</strong> ({{ $payslip->employee->employee_code }})<br>
        <span class="muted">{{ $payslip->employee->designation?->name }}{{ $payslip->employee->department ? ', '.$payslip->employee->department->name : '' }}</span></td>
    <td class="right"><span class="muted">Paid days</span> {{ $calc['paid_days'] }} of {{ $calc['working_days'] }}<br><span class="muted">Payroll</span> {{ $payslip->payroll->number }}</td>
</tr></table>
<table class="lines">
    <thead><tr><th>Item</th><th class="right">Earnings</th><th class="right">Deductions</th></tr></thead>
    <tbody>
    @foreach ($payslip->items as $item)
        <tr><td>{{ $item->name }}</td>
            <td class="right">{{ $item->type === 'earning' ? Money::display($item->amount) : '' }}</td>
            <td class="right">{{ $item->type === 'earning' ? '' : Money::display($item->amount) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td>Gross pay</td><td class="right">{{ Money::display($payslip->gross_pay) }}</td></tr>
    <tr><td>Deductions and tax</td><td class="right">-{{ Money::display(Money::of($payslip->total_deductions)->plus($payslip->tax)) }}</td></tr>
    <tr class="grand"><td>Net pay</td><td class="right">{{ $organization->currency }} {{ Money::display($payslip->net_pay) }}</td></tr>
</table>
<p class="muted">Tax rules used: {{ $calc['rule_set']['name'] }}, in force from {{ $calc['rule_set']['effective_from'] }}.</p>
@endsection
