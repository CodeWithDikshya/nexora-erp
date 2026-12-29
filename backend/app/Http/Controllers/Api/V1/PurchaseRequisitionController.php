<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseRequisitionRequest;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\PurchaseRequisitionResource;
use App\Models\PurchaseRequisition;
use App\Services\PurchasingService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseRequisitionController extends Controller
{
    public function __construct(private readonly PurchasingService $purchasing) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PurchaseRequisitionResource::collection(ListQuery::paginate(PurchaseRequisition::with('items.product', 'creator'), $request, search: ['number', 'note'], sort: ['created_at'], filter: ['status']));
    }

    public function show(PurchaseRequisition $requisition): PurchaseRequisitionResource
    {
        return PurchaseRequisitionResource::make($requisition->load('items.product', 'creator'));
    }

    public function store(PurchaseRequisitionRequest $request): JsonResponse
    {
        return $this->show($this->purchasing->createRequisition($request->validated(), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function review(ReviewRequest $request, PurchaseRequisition $requisition): PurchaseRequisitionResource
    {
        return $this->show($this->purchasing->reviewRequisition($requisition, $request->boolean('approve'), $request->user()));
    }
}
