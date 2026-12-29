<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Services\DashboardService;
use App\Services\ReportService;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Read-only views across modules: dashboard, reports, search and the audit log. */
class InsightController extends Controller
{
    public function __construct(private readonly Tenant $tenant) {}

    public function dashboard(Request $request, DashboardService $dashboard): JsonResponse
    {
        [$from, $to] = $this->range($request, $this->tenant->now()->subMonths(5)->startOfMonth()->toDateString());
        $scope = md5(implode(',', $this->tenant->permissions()));

        return response()->json(['data' => Cache::remember("dashboard:{$this->tenant->id()}:{$scope}:{$from}:{$to}", 60, fn () => json_decode(json_encode($dashboard->build($from, $to)), true))]);
    }

    public function reports(): JsonResponse
    {
        return response()->json(['data' => collect(ReportService::REPORTS)->filter(fn ($r) => $this->tenant->can($r[0]))->map(fn ($r, $key) => ['key' => $key, 'name' => $r[1], 'dated' => $r[2]])->values()]);
    }

    public function report(Request $request, string $report, ReportService $reports): JsonResponse
    {
        $query = $this->reportQuery($request, $report, $reports);
        $page = $query->toBase()->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return response()->json([
            'columns' => collect($reports->columns($report))->map(fn ($c, $key) => ['key' => $key, 'label' => $c[0], 'kind' => $c[1]])->values(),
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function exportReport(Request $request, string $report, ReportService $reports): StreamedResponse
    {
        $query = $this->reportQuery($request, $report, $reports)->toBase();
        $columns = $reports->columns($report);

        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read names in any script
            fputcsv($out, array_column($columns, 0), escape: '');
            foreach ($query->cursor() as $row) {
                fputcsv($out, array_map(fn ($key) => self::safeCell($row->{$key}), array_keys($columns)), escape: '');
            }
            fclose($out);
        }, "{$report}-{$this->tenant->today()}.csv", ['Content-Type' => 'text/csv']);
    }

    public function search(Request $request): JsonResponse
    {
        $term = $request->validate(['q' => ['required', 'string', 'min:2', 'max:80']])['q'];
        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = [];
        $add = function (Permission $permission, callable $find) use (&$results) {
            if ($this->tenant->can($permission)) {
                array_push($results, ...$find());
            }
        };
        $row = fn (string $type, string $title, ?string $detail, string $link) => compact('type', 'title', 'detail', 'link');

        $add(Permission::EmployeesView, fn () => Employee::where(fn ($q) => $q->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('employee_code', 'like', $like))->limit(5)->get()
            ->map(fn ($e) => $row('Employee', $e->full_name, $e->employee_code, "/employees/{$e->id}"))->all());
        $add(Permission::InventoryView, fn () => Product::where(fn ($q) => $q->where('name', 'like', $like)->orWhere('sku', 'like', $like))->limit(5)->get()
            ->map(fn ($p) => $row('Product', $p->name, $p->sku, "/inventory/products?search={$p->sku}"))->all());
        $add(Permission::CustomersView, fn () => Customer::where('name', 'like', $like)->limit(5)->get()->map(fn ($c) => $row('Customer', $c->name, $c->phone, "/customers/{$c->id}"))->all());
        $add(Permission::PurchasesView, fn () => PurchaseOrder::where('number', 'like', $like)->limit(5)->get()->map(fn ($o) => $row('Purchase order', $o->number, $o->status->value, "/purchase-orders/{$o->id}"))->all());
        $add(Permission::SalesView, fn () => SalesOrder::where('number', 'like', $like)->limit(5)->get()->map(fn ($o) => $row('Sales order', $o->number, $o->status->value, "/sales-orders/{$o->id}"))->all());
        $add(Permission::InvoicesView, fn () => Invoice::where('number', 'like', $like)->limit(5)->get()->map(fn ($i) => $row('Invoice', $i->number, $i->status->value, "/invoices/{$i->id}"))->all());

        return response()->json(['data' => $results]);
    }

    public function auditLogs(Request $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection(ListQuery::paginate(AuditLog::with('user')->where('organization_id', $this->tenant->id()), $request,
            search: ['action', 'subject_label', 'user.name'], filter: ['user_id', 'subject_type'], default: '-created_at', dateColumn: 'created_at'));
    }

    private function reportQuery(Request $request, string $report, ReportService $reports): Builder
    {
        abort_unless(isset(ReportService::REPORTS[$report]), 404);
        abort_unless($this->tenant->can(ReportService::REPORTS[$report][0]), 403);
        [$from, $to] = $this->range($request, $this->tenant->now()->startOfMonth()->toDateString());

        return $reports->query($report, $from, $to, $this->tenant->now()->format('P'));
    }

    /** @return array{string, string} */
    private function range(Request $request, string $defaultFrom): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $to = $data['to'] ?? $this->tenant->today();

        return [min($data['from'] ?? $defaultFrom, $to), $to];
    }

    /** A cell that starts like a formula could run in the reader's spreadsheet, so it is quoted. */
    private static function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($value) ? "'".$value : $value;
    }
}
