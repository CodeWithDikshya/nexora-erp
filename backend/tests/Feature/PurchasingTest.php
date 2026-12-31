<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    private User $buyer;

    private User $admin;

    private Product $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buyer = $this->user(RoleKey::InventoryManager);
        $this->admin = $this->user(RoleKey::OrganizationAdmin);
        $this->item = $this->product();
    }

    private function order(?User $by = null): array
    {
        return $this->as($by ?? $this->buyer)->postJson('/api/v1/purchase-orders', [
            'supplier_id' => $this->supplier()->id, 'warehouse_id' => $this->warehouse()->id, 'order_date' => '2026-06-01',
            'items' => [['product_id' => $this->item->id, 'quantity' => '10', 'unit_price' => '50']],
        ])->assertCreated()->json('data');
    }

    private function approved(): array
    {
        $order = $this->order();
        $this->postJson("/api/v1/purchase-orders/{$order['id']}/submit")->assertOk();
        $this->as($this->admin)->postJson("/api/v1/purchase-orders/{$order['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        return $order;
    }

    private function receive(array $order, string $quantity, ?string $key = null): TestResponse
    {
        return $this->as($this->buyer)->postJson("/api/v1/purchase-orders/{$order['id']}/receipts", [
            'request_key' => $key ?? (string) Str::uuid(), 'items' => [['purchase_order_item_id' => $order['items'][0]['id'], 'quantity' => $quantity]],
        ]);
    }

    private function onHand(): string
    {
        return $this->within(fn () => (string) (StockLevel::where('product_id', $this->item->id)->value('on_hand') ?? '0.000'));
    }

    public function test_stock_rises_only_when_goods_are_received(): void
    {
        $order = $this->approved();
        $this->assertSame('0.000', $this->onHand());

        $this->receive($order, '4')->assertOk()->assertJsonPath('data.status', 'partially_received')->assertJsonPath('data.received_value', '226.00');
        $this->assertSame('4.000', $this->onHand());
        $this->receive($order, '6')->assertOk()->assertJsonPath('data.status', 'received')->assertJsonPath('data.received_value', '565.00');
        $this->assertSame('10.000', $this->onHand());
        $this->assertSame(2, $this->within(fn () => StockMovement::count()));
    }

    public function test_an_unapproved_order_cannot_be_received(): void
    {
        $this->receive($this->order(), '1')->assertConflict()->assertJsonPath('code', 'invalid_status');
    }

    public function test_more_than_the_ordered_quantity_cannot_be_received(): void
    {
        $order = $this->approved();
        $this->receive($order, '11')->assertUnprocessable()->assertJsonPath('code', 'over_receipt');
        $this->assertSame('0.000', $this->onHand()); // the whole receipt rolled back
    }

    public function test_sending_the_same_receipt_twice_counts_once(): void
    {
        $order = $this->approved();
        $key = (string) Str::uuid();
        $this->receive($order, '4', $key)->assertOk();
        $this->receive($order, '4', $key)->assertOk();
        $this->assertSame('4.000', $this->onHand());
    }

    public function test_the_creator_cannot_approve_their_own_order_unless_the_organization_allows_it(): void
    {
        $order = $this->order($this->admin);
        $this->postJson("/api/v1/purchase-orders/{$order['id']}/submit")->assertOk();
        $this->postJson("/api/v1/purchase-orders/{$order['id']}/approve")->assertForbidden()->assertJsonPath('code', 'self_approval');

        $this->org->update(['settings' => ['allow_self_approval' => true]]);
        $this->as($this->admin)->postJson("/api/v1/purchase-orders/{$order['id']}/approve")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase_order.approved', 'changes->self_approved' => true]);
    }

    public function test_suppliers_are_paid_only_for_what_arrived(): void
    {
        $order = $this->approved();
        $this->receive($order, '4');
        $pay = fn (string $amount) => $this->asRole(RoleKey::Accountant)->postJson("/api/v1/purchase-orders/{$order['id']}/payments", ['request_key' => (string) Str::uuid(), 'amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-06-05']);
        $this->travelTo('2026-06-10');

        $pay('226.01')->assertUnprocessable()->assertJsonPath('code', 'overpayment');
        $pay('226.00')->assertOk()->assertJsonPath('data.paid_total', '226.00');
    }

    public function test_average_cost_follows_receipts(): void
    {
        $this->receive($this->approved(), '10'); // 10 at 50
        $this->as($this->buyer)->postJson('/api/v1/stock/adjustments', ['product_id' => $this->item->id, 'warehouse_id' => $this->warehouse()->id, 'quantity_change' => '10', 'reason' => 'opening_stock'])->assertCreated(); // 10 at 60
        $this->assertSame('55.0000', $this->within(fn () => $this->item->fresh()->average_cost));
    }

    public function test_the_approver_is_notified(): void
    {
        $order = $this->order();
        $this->postJson("/api/v1/purchase-orders/{$order['id']}/submit");
        $this->as($this->admin)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.kind', 'purchase_order');
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->buyer->id)->count());
    }
}
