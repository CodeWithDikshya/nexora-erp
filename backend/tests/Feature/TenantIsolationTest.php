<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Exceptions\MissingTenantException;
use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Product;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PurchasingService;
use App\Services\SalesService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    private Organization $other;

    /** @var array<string, int> */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();
        $this->other = $this->makeOrganization('Other');
        $owner = $this->user(RoleKey::OrganizationAdmin, $this->other);
        $product = $this->product(org: $this->other);
        $line = ['product_id' => $product->id, 'quantity' => '1', 'unit_price' => '10'];
        $this->ids = $this->within(fn () => [
            'employees' => $this->employee(org: $this->other)->id,
            'products' => $product->id,
            'warehouses' => $this->warehouse($this->other)->id,
            'suppliers' => $supplier = $this->supplier($this->other)->id,
            'customers' => $customer = $this->customer($this->other)->id,
            'purchase-orders' => app(PurchasingService::class)->create(['supplier_id' => $supplier, 'warehouse_id' => $this->warehouse($this->other)->id, 'order_date' => '2026-01-01', 'items' => [$line]], $owner)->id,
            'purchase-requisitions' => app(PurchasingService::class)->createRequisition(['items' => [['product_id' => $product->id, 'quantity' => '1']]], $owner)->id,
            'sales-orders' => app(SalesService::class)->create(['customer_id' => $customer, 'warehouse_id' => $this->warehouse($this->other)->id, 'order_date' => '2026-01-01', 'items' => [$line]], $owner)->id,
            'invoices' => app(InvoiceService::class)->create(['customer_id' => $customer, 'items' => [[...$line, 'description' => 'x']]], $owner)->id,
            'expenses' => app(ExpenseService::class)->save(null, ['expense_category_id' => ExpenseCategory::first()->id, 'description' => 'x', 'amount' => '5', 'expense_date' => '2026-01-01'], null, $owner)->id,
        ], $this->other);
    }

    public function test_another_organizations_records_look_like_they_do_not_exist(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin);
        foreach ($this->ids as $uri => $id) {
            $this->getJson("/api/v1/$uri/$id")->assertNotFound();
        }
        foreach (["purchase-orders/{$this->ids['purchase-orders']}/submit", "sales-orders/{$this->ids['sales-orders']}/confirm", "invoices/{$this->ids['invoices']}/issue"] as $uri) {
            $this->postJson("/api/v1/$uri")->assertNotFound();
        }
        $this->deleteJson("/api/v1/warehouses/{$this->ids['warehouses']}")->assertNotFound();
    }

    public function test_lists_never_include_another_organizations_records(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin);
        foreach (['employees', 'products', 'suppliers', 'customers', 'purchase-orders', 'purchase-requisitions', 'sales-orders', 'invoices', 'expenses', 'stock/movements', 'audit-logs?search=Other'] as $uri) {
            $this->getJson("/api/v1/$uri")->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->getJson('/api/v1/reports/inventory')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/search?q=Widget')->assertOk()->assertJsonPath('data', []);
    }

    public function test_choosing_an_organization_you_do_not_belong_to_is_refused(): void
    {
        $this->as($this->user(RoleKey::OrganizationAdmin), $this->other)->getJson('/api/v1/products')->assertForbidden();
    }

    public function test_ids_from_another_organization_cannot_be_used_in_a_form(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin)->postJson('/api/v1/invoices', [
            'customer_id' => $this->ids['customers'], 'items' => [['product_id' => $this->ids['products'], 'description' => 'x', 'quantity' => '1', 'unit_price' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['customer_id', 'items.0.product_id']);
    }

    public function test_an_organization_id_in_the_body_is_ignored(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin)->postJson('/api/v1/customers', ['name' => 'Mine', 'organization_id' => $this->other->id])->assertCreated();
        $this->assertDatabaseHas('customers', ['name' => 'Mine', 'organization_id' => $this->org->id]);
    }

    public function test_the_database_itself_refuses_a_cross_organization_link(): void
    {
        $mine = $this->customer();
        $this->expectException(QueryException::class);
        DB::table('invoices')->insert(['organization_id' => $this->other->id, 'customer_id' => $mine->id]);
    }

    public function test_querying_without_an_organization_fails_instead_of_returning_everything(): void
    {
        $this->expectException(MissingTenantException::class);
        Product::count();
    }
}
