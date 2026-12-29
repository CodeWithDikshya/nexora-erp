<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeliveryRequest;
use App\Http\Requests\SalesOrderRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\SalesOrderResource;
use App\Models\SalesOrder;
use App\Services\InvoiceService;
use App\Services\SalesService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SalesOrderController extends Controller
{
    public function __construct(private readonly SalesService $sales) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SalesOrderResource::collection(ListQuery::paginate(SalesOrder::with('customer', 'warehouse'), $request,
            search: ['number', 'customer.name'], sort: ['number', 'order_date', 'total'], filter: ['status', 'customer_id'], dateColumn: 'order_date'));
    }

    public function show(SalesOrder $order): SalesOrderResource
    {
        return SalesOrderResource::make($order->load('customer', 'warehouse', 'items.product', 'deliveries.items.orderItem', 'deliveries.creator', 'invoices', 'creator'));
    }

    public function store(SalesOrderRequest $request): JsonResponse
    {
        return $this->show($this->sales->create($request->validated(), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function update(SalesOrderRequest $request, SalesOrder $order): SalesOrderResource
    {
        return $this->show($this->sales->update($order, $request->validated()));
    }

    public function confirm(SalesOrder $order): SalesOrderResource
    {
        return $this->show($this->sales->confirm($order));
    }

    public function cancel(SalesOrder $order): SalesOrderResource
    {
        return $this->show($this->sales->cancel($order));
    }

    public function deliver(DeliveryRequest $request, SalesOrder $order): SalesOrderResource
    {
        $this->sales->deliver($order, $request->validated(), $request->user());

        return $this->show($order->refresh());
    }

    public function invoice(Request $request, SalesOrder $order, InvoiceService $invoices): JsonResponse
    {
        return InvoiceResource::make($invoices->createFromOrder($order, $request->user())->refresh())->response()->setStatusCode(201);
    }
}
