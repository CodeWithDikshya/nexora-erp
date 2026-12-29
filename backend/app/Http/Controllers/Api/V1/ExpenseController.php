<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ExpenseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequest;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Services\ExpenseService;
use App\Services\PaymentService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function __construct(private readonly ExpenseService $expenses) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ExpenseResource::collection(ListQuery::paginate(Expense::with('category', 'creator'), $request, search: ['number', 'description'],
            sort: ['number', 'expense_date', 'amount'], filter: ['status', 'expense_category_id'], default: '-expense_date', dateColumn: 'expense_date'));
    }

    public function show(Expense $expense): ExpenseResource
    {
        return ExpenseResource::make($expense->load('category', 'creator', 'payments.creator'));
    }

    public function store(ExpenseRequest $request): JsonResponse
    {
        return $this->show($this->expenses->save(null, $request->safe()->except('attachment'), $request->file('attachment'), $request->user())->refresh())->response()->setStatusCode(201);
    }

    public function update(ExpenseRequest $request, Expense $expense): ExpenseResource
    {
        $this->authorize('update', $expense);

        return $this->show($this->expenses->save($expense, $request->safe()->except('attachment'), $request->file('attachment'), $request->user()));
    }

    public function review(ReviewRequest $request, Expense $expense): ExpenseResource
    {
        return $this->show($this->expenses->review($expense, $request->boolean('approve') ? ExpenseStatus::Approved : ExpenseStatus::Rejected, $request->validated('note'), $request->user()));
    }

    public function pay(PaymentRequest $request, Expense $expense, PaymentService $payments): ExpenseResource
    {
        $payments->payExpense($expense, $request->validated(), $request->user());

        return $this->show($expense->refresh());
    }

    public function attachment(Expense $expense): StreamedResponse
    {
        abort_if($expense->attachment_path === null, 404);

        return Storage::disk('local')->download($expense->attachment_path, $expense->attachment_name, ['X-Content-Type-Options' => 'nosniff']);
    }
}
