@extends('pdf.layout')
@use('App\Support\Money')
@section('title', $invoice->number ?? 'Draft invoice')
@section('content')
<table class="top"><tr>
    <td>
        <h1>{{ $organization->name }}</h1>
        <div class="muted">{{ $organization->address }}<br>{{ $organization->phone }} {{ $organization->email }}</div>
    </td>
    <td class="right">
        <h1>{{ $invoice->status->value === 'draft' ? 'Draft invoice' : 'Invoice' }}</h1>
        <div>{{ $invoice->number }}</div>
        @if ($invoice->status->value === 'void')<div><strong>VOID</strong></div>@endif
    </td>
</tr><tr>
    <td>
        <div class="muted">Bill to</div>
        <strong>{{ $invoice->customer->name }}</strong><br>{{ $invoice->customer->address }}
        @if ($invoice->customer->tax_number)<br>Tax no. {{ $invoice->customer->tax_number }}@endif
    </td>
    <td class="right">
        @if ($invoice->issue_date)<span class="muted">Issued</span> {{ $invoice->issue_date->format('j M Y') }}<br>@endif
        @if ($invoice->due_date)<span class="muted">Due</span> {{ $invoice->due_date->format('j M Y') }}@endif
    </td>
</tr></table>
<table class="lines">
    <thead><tr><th>Description</th><th class="right">Quantity</th><th class="right">Unit price</th><th class="right">Discount</th><th class="right">Tax</th><th class="right">Total</th></tr></thead>
    <tbody>
    @foreach ($invoice->items as $item)
        <tr>
            <td>{{ $item->description }}</td>
            <td class="right">{{ rtrim(rtrim($item->quantity, '0'), '.') }}</td>
            <td class="right">{{ Money::display($item->unit_price) }}</td>
            <td class="right">{{ Money::display($item->discount_amount) }}</td>
            <td class="right">{{ Money::display($item->tax_amount) }}</td>
            <td class="right">{{ Money::display($item->line_total) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<table class="totals">
    <tr><td>Subtotal</td><td class="right">{{ Money::display($invoice->subtotal) }}</td></tr>
    <tr><td>Discount</td><td class="right">-{{ Money::display($invoice->discount_total) }}</td></tr>
    <tr><td>Tax</td><td class="right">{{ Money::display($invoice->tax_total) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="right">{{ $organization->currency }} {{ Money::display($invoice->total) }}</td></tr>
    <tr><td>Paid</td><td class="right">{{ Money::display($invoice->paid_total) }}</td></tr>
    <tr><td><strong>Balance due</strong></td><td class="right"><strong>{{ Money::display(Money::of($invoice->total)->minus($invoice->paid_total)) }}</strong></td></tr>
</table>
@if ($invoice->notes)<p class="muted">{{ $invoice->notes }}</p>@endif
@endsection
