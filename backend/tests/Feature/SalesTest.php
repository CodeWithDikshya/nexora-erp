<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

class SalesTest extends TestCase
{
    private Product $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->item = $this->product();
        $this->stock($this->item, '10');
    }

    private function order(string $quantity, array $line = []): array
    {
        return $this->asRole(RoleKey::SalesManager)->postJson('/api/v1/sales-orders', [
            'customer_id' => $this->customer()->id, 'warehouse_id' => $this->warehouse()->id, 'order_date' => '2026-06-01',
            'items' => [['product_id' => $this->item->id, 'quantity' => $quantity, ...$line]],
        ])->assertCreated()->json('data');
    }

    private function deliver(array $order, string $quantity): TestResponse
    {
        return $this->asRole(RoleKey::InventoryManager)->postJson("/api/v1/sales-orders/{$order['id']}/deliveries", [
            'request_key' => (string) Str::uuid(), 'items' => [['sales_order_item_id' => $order['items'][0]['id'], 'quantity' => $quantity]],
        ]);
    }

    /** @return array{string, string} */
    private function level(): array
    {
        return $this->within(fn () => array_values(StockLevel::where('product_id', $this->item->id)->first()->only(['on_hand', 'reserved'])));
    }

    public function test_the_price_comes_from_the_product_not_the_request(): void
    {
        $this->assertSame('226.00', $this->order('2', ['unit_price' => '0.01', 'tax_percent' => '0'])['total']);
    }

    public function test_confirming_reserves_stock_and_delivering_removes_it(): void
    {
        $order = $this->order('6');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/confirm")->assertOk();
        $this->assertSame(['10.000', '6.000'], $this->level());

        $this->deliver($order, '2')->assertOk()->assertJsonPath('data.status', 'partially_delivered');
        $this->assertSame(['8.000', '4.000'], $this->level());
        $this->deliver($order, '4')->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->assertSame(['4.000', '0.000'], $this->level());
        $this->artisan('stock:reconcile')->assertSuccessful();
    }

    public function test_the_same_stock_cannot_be_promised_twice(): void
    {
        $first = $this->order('6');
        $this->postJson("/api/v1/sales-orders/{$first['id']}/confirm")->assertOk();
        $second = $this->order('5');
        $this->postJson("/api/v1/sales-orders/{$second['id']}/confirm")->assertConflict()->assertJsonPath('code', 'insufficient_stock')
            ->assertJsonPath('message', 'Not enough stock of Widget. Available: 4 pcs.');
    }

    public function test_cancelling_releases_the_reservation(): void
    {
        $order = $this->order('6');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/confirm");
        $this->postJson("/api/v1/sales-orders/{$order['id']}/cancel")->assertOk();
        $this->assertSame(['10.000', '0.000'], $this->level());
    }

    public function test_an_adjustment_cannot_take_reserved_or_missing_stock(): void
    {
        $order = $this->order('6');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/confirm");
        $this->asRole(RoleKey::InventoryManager)->postJson('/api/v1/stock/adjustments', ['product_id' => $this->item->id, 'warehouse_id' => $this->warehouse()->id, 'quantity_change' => '-5', 'reason' => 'damaged'])
            ->assertConflict()->assertJsonPath('code', 'insufficient_stock');
    }

    public function test_the_database_refuses_negative_stock(): void
    {
        $this->expectException(QueryException::class);
        DB::table('stock_levels')->update(['on_hand' => -1]);
    }

    public function test_the_ledger_cannot_be_rewritten(): void
    {
        $this->expectException(LogicException::class);
        $this->within(fn () => StockMovement::first()->update(['quantity' => 5]));
    }

    public function test_a_transfer_moves_stock_without_changing_the_total(): void
    {
        $this->asRole(RoleKey::InventoryManager);
        $second = $this->postJson('/api/v1/warehouses', ['name' => 'Second', 'code' => 'TWO'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/stock/transfers', ['from_warehouse_id' => $this->warehouse()->id, 'to_warehouse_id' => $second, 'items' => [['product_id' => $this->item->id, 'quantity' => '4']]])->assertCreated();
        $this->getJson("/api/v1/products/{$this->item->id}")->assertJsonPath('data.on_hand', '10.000')->assertJsonCount(2, 'data.stock_levels');
    }

    public function test_crossing_the_reorder_level_notifies_the_inventory_manager_once(): void
    {
        $manager = $this->user(RoleKey::InventoryManager);
        $this->within(fn () => $this->item->update(['reorder_level' => 5]));
        foreach (['-5', '-1'] as $change) {
            $this->as($manager)->postJson('/api/v1/stock/adjustments', ['product_id' => $this->item->id, 'warehouse_id' => $this->warehouse()->id, 'quantity_change' => $change, 'reason' => 'damaged'])->assertCreated();
        }
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $manager->id)->count());
        $this->getJson('/api/v1/products?low_stock=1')->assertJsonPath('meta.total', 1);
    }
}
