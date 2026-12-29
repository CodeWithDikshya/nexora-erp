<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\GoodsReceiptRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\PurchaseOrderRequest;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\PaymentService;
use App\Services\PurchasingService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchasingService $purchasing) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PurchaseOrderResource::collection(ListQuery::paginate(PurchaseOrder::with('supplier', 'warehouse'), $request,
            search: ['number', 'supplier.name'], sort: ['number', 'order_date', 'total'], filter: ['status', 'supplier_id'], dateColumn: 'order_date'));
    }

    public function show(PurchaseOrder $order): PurchaseOrderResource
    {
        return PurchaseOrderResource::make($order->load('supplier', 'warehouse', 'items.product', 'receipts.items.orderItem', 'receipts.creator', 'payments.creator', 'creator', 'approver'));
    }

    public function store(PurchaseOrderRequest $request): JsonResponse
    {
        return $this->show($this->purchasing->create($request->validated(), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->show($this->purchasing->update($order, $request->validated()));
    }

    public function submit(PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->show($this->purchasing->submit($order));
    }

    public function approve(Request $request, PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->show($this->purchasing->approve($order, $request->user()));
    }

    public function reject(PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->show($this->purchasing->reject($order));
    }

    public function cancel(PurchaseOrder $order): PurchaseOrderResource
    {
        return $this->show($this->purchasing->cancel($order));
    }

    public function receive(GoodsReceiptRequest $request, PurchaseOrder $order): PurchaseOrderResource
    {
        $this->purchasing->receive($order, $request->validated(), $request->user());

        return $this->show($order->refresh());
    }

    public function pay(PaymentRequest $request, PurchaseOrder $order, PaymentService $payments): PurchaseOrderResource
    {
        $payments->paySupplier($order, $request->validated(), $request->user());

        return $this->show($order->refresh());
    }
}
