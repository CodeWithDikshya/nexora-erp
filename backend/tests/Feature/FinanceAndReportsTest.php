<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinanceAndReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-09-15 06:00:00');
    }

    private function expense(string $amount = '500', string $text = 'Fuel'): int
    {
        return $this->postJson('/api/v1/expenses', ['expense_category_id' => $this->within(fn () => ExpenseCategory::first()->id), 'description' => $text, 'amount' => $amount, 'expense_date' => '2026-09-10'])->assertCreated()->json('data.id');
    }

    public function test_an_expense_is_approved_by_someone_else_before_it_is_paid(): void
    {
        $accountant = $this->user(RoleKey::Accountant);
        $id = $this->as($accountant)->expense();
        $payment = ['request_key' => (string) Str::uuid(), 'amount' => '500', 'method' => 'cash', 'paid_on' => '2026-09-15'];
        $this->postJson("/api/v1/expenses/$id/payments", $payment)->assertConflict();
        $this->postJson("/api/v1/expenses/$id/review", ['approve' => true])->assertForbidden();
        $this->asRole(RoleKey::OrganizationAdmin)->postJson("/api/v1/expenses/$id/review", ['approve' => true])->assertOk();
        $this->as($accountant)->postJson("/api/v1/expenses/$id/payments", $payment)->assertOk()->assertJsonPath('data.status', 'paid');
    }

    public function test_the_dashboard_counts_real_records_and_hides_what_a_role_cannot_see(): void
    {
        $admin = $this->user(RoleKey::OrganizationAdmin);
        $id = $this->as($admin)->postJson('/api/v1/invoices', ['customer_id' => $this->customer()->id, 'items' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '1000']]])->json('data.id');
        $this->getJson('/api/v1/dashboard')->assertJsonPath('data.revenue', '0.00'); // a draft is not revenue
        $this->postJson("/api/v1/invoices/$id/issue")->assertOk();
        $this->travel(2)->minutes(); // past the cache
        $this->getJson('/api/v1/dashboard')->assertJsonPath('data.revenue', '1000.00')->assertJsonPath('data.customers', 1);
        $this->asRole(RoleKey::InventoryManager)->getJson('/api/v1/dashboard')->assertOk()->assertJsonMissingPath('data.revenue')->assertJsonMissingPath('data.employees');
    }

    public function test_every_report_runs_and_exports(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin);
        $reports = $this->getJson('/api/v1/reports')->assertJsonCount(9, 'data')->json('data');
        foreach ($reports as $report) {
            $this->getJson("/api/v1/reports/{$report['key']}?from=2026-01-01&to=2026-12-31")->assertOk();
            $this->get("/api/v1/reports/{$report['key']}/export?from=2026-01-01&to=2026-12-31")->assertOk();
        }
    }

    public function test_csv_export_neutralizes_spreadsheet_formulas(): void
    {
        $this->employee(extra: ['first_name' => '=HYPERLINK("http://bad.example")']);
        $csv = $this->asRole(RoleKey::HrManager)->get('/api/v1/reports/employees/export')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_list_queries_do_not_grow_with_the_number_of_rows(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            $this->getJson('/api/v1/sales-orders?per_page=100')->assertOk();

            return count(DB::getQueryLog());
        };
        $admin = $this->user(RoleKey::OrganizationAdmin);
        $body = fn () => ['customer_id' => $this->customer()->id, 'warehouse_id' => $this->warehouse()->id, 'order_date' => '2026-09-01', 'items' => [['product_id' => $this->product()->id, 'quantity' => '1']]];
        $this->as($admin)->postJson('/api/v1/sales-orders', $body())->assertCreated();
        DB::enableQueryLog();
        $one = $count();
        foreach (range(1, 12) as $_) {
            $this->postJson('/api/v1/sales-orders', $body())->assertCreated();
        }
        $this->assertSame($one, $count());
    }

    public function test_sorting_and_paging_only_accept_known_values(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin)->getJson('/api/v1/products?sort=(select 1)&per_page=99999')->assertOk()->assertJsonPath('meta.per_page', 100);
    }

    public function test_a_record_in_use_cannot_be_deleted(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin);
        $category = $this->postJson('/api/v1/product-categories', ['name' => 'Used'])->json('data.id');
        $this->within(fn () => $this->product(['product_category_id' => $category]));
        $this->deleteJson("/api/v1/product-categories/$category")->assertConflict()->assertJsonPath('code', 'in_use');
    }
}
