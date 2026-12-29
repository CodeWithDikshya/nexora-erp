<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Http\Requests\PartyRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CustomerController extends MasterDataController
{
    protected string $model = Customer::class;

    protected string $request = PartyRequest::class;

    protected array $search = ['name', 'contact_person', 'email', 'phone'];

    protected array $filter = ['is_active'];

    /** Sales history and what the customer still owes. */
    public function summary(int $id): JsonResponse
    {
        $customer = Customer::findOrFail($id);
        $invoices = Invoice::where('customer_id', $id)->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid]);

        return response()->json(['data' => [
            'customer' => $customer->only(['id', 'name', 'contact_person', 'email', 'phone', 'address', 'tax_number', 'is_active']),
            'billed' => Money::round((string) (clone $invoices)->sum('total')),
            'paid' => Money::round((string) (clone $invoices)->sum('paid_total')),
            'outstanding' => Money::round((string) (clone $invoices)->sum(DB::raw('total - paid_total'))),
            'orders' => SalesOrder::where('customer_id', $id)->latest('id')->limit(10)->get(['id', 'number', 'order_date', 'status', 'total']),
        ]]);
    }
}
