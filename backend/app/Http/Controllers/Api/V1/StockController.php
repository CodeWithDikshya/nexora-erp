<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockAdjustmentRequest;
use App\Http\Requests\StockTransferRequest;
use App\Http\Resources\StockMovementResource;
use App\Http\Resources\StockTransferResource;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Services\StockService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockController extends Controller
{
    public function __construct(private readonly StockService $stock) {}

    public function movements(Request $request): AnonymousResourceCollection
    {
        return StockMovementResource::collection(ListQuery::paginate(StockMovement::with('product', 'warehouse', 'creator'), $request,
            search: ['reference_number', 'product.name', 'product.sku'], sort: ['created_at'], filter: ['product_id', 'warehouse_id', 'type'], dateColumn: 'created_at'));
    }

    public function adjust(StockAdjustmentRequest $request): JsonResponse
    {
        $adjustment = $this->stock->adjust($request->validated(), $request->user());

        return response()->json(['data' => $adjustment->only(['id', 'number', 'product_id', 'warehouse_id', 'quantity_change', 'reason', 'note'])], 201);
    }

    public function transfers(Request $request): AnonymousResourceCollection
    {
        return StockTransferResource::collection(ListQuery::paginate(StockTransfer::with('fromWarehouse', 'toWarehouse', 'items.product', 'creator'), $request, search: ['number'], sort: ['created_at']));
    }

    public function transfer(StockTransferRequest $request): JsonResponse
    {
        $transfer = $this->stock->transfer($request->validated(), $request->user());

        return StockTransferResource::make($transfer->load('fromWarehouse', 'toWarehouse', 'items.product', 'creator'))->response()->setStatusCode(201);
    }
}
