<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\InvoicePreviewRequest;
use App\Http\Requests\InvoiceRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\VoidInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    public function __construct(private readonly InvoiceService $invoices, private readonly Tenant $tenant) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Invoice::with('customer')->when($request->boolean('overdue'), fn ($q) => $q
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid])->whereDate('due_date', '<', $this->tenant->today()));

        return InvoiceResource::collection(ListQuery::paginate($query, $request, search: ['number', 'customer.name'],
            sort: ['number', 'issue_date', 'due_date', 'total'], filter: ['status', 'customer_id'], dateColumn: 'issue_date'));
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make($invoice->load('customer', 'salesOrder', 'items.product', 'payments.creator', 'creator'));
    }

    /** Totals for the form while it is being filled in, from the same code that saves the invoice. */
    public function preview(InvoicePreviewRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->invoices->price($request->validated('items'))]);
    }

    public function store(InvoiceRequest $request): JsonResponse
    {
        return $this->show($this->invoices->create($request->validated(), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function update(InvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        return $this->show($this->invoices->update($invoice, $request->validated()));
    }

    public function issue(Invoice $invoice): InvoiceResource
    {
        return $this->show($this->invoices->issue($invoice));
    }

    public function void(VoidInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        return $this->show($this->invoices->void($invoice, $request->validated('reason')));
    }

    public function pay(PaymentRequest $request, Invoice $invoice, PaymentService $payments): InvoiceResource
    {
        $payments->receive($invoice, $request->validated(), $request->user());

        return $this->show($invoice->refresh());
    }

    public function pdf(Invoice $invoice): Response
    {
        return Pdf::loadView('pdf.invoice', ['invoice' => $invoice->load('customer', 'items'), 'organization' => $this->tenant->organization()])
            ->setPaper('a4')->download(($invoice->number ?? "draft-{$invoice->id}").'.pdf');
    }
}
