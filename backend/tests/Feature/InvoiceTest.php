<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountant = $this->user(RoleKey::Accountant);
        $this->travelTo('2026-09-15 06:00:00');
        $this->as($this->accountant);
    }

    private function draft(string $price = '100.00', array $extra = []): array
    {
        return $this->postJson('/api/v1/invoices', [
            'customer_id' => $this->customer()->id,
            'items' => [['description' => 'Service', 'quantity' => '2', 'unit_price' => $price, 'tax_rate_id' => $this->within(fn () => TaxRate::firstWhere('rate', 13)->id)]], ...$extra,
        ])->assertCreated()->json('data');
    }

    private function issued(): array
    {
        return $this->postJson('/api/v1/invoices/'.$this->draft()['id'].'/issue')->assertOk()->json('data');
    }

    private function pay(int $id, string $amount, ?string $key = null): TestResponse
    {
        return $this->postJson("/api/v1/invoices/$id/payments", ['request_key' => $key ?? (string) Str::uuid(), 'amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-09-15']);
    }

    public function test_totals_sent_by_the_browser_are_ignored(): void
    {
        $this->assertSame('226.00', $this->draft(extra: ['total' => '1.00', 'paid_total' => '226.00', 'status' => 'paid'])['total']);
        $this->assertDatabaseHas('invoices', ['total' => '226.00', 'paid_total' => '0.00', 'status' => 'draft']);
    }

    public function test_numbers_are_given_on_issue_and_have_no_gaps(): void
    {
        $this->assertNull($this->draft()['number']); // an abandoned draft uses no number
        $this->assertSame('INV-2026-00001', $this->issued()['number']);
        $zero = $this->draft('0');
        $this->postJson("/api/v1/invoices/{$zero['id']}/issue")->assertUnprocessable();
        $this->assertSame('INV-2026-00002', $this->issued()['number']);
    }

    public function test_numbering_restarts_with_the_fiscal_year(): void
    {
        $this->travelTo('2027-07-16 06:00:00');
        $this->assertSame('INV-2026-00001', $this->issued()['number']);
        $this->travelTo('2027-07-17 06:00:00');
        $this->assertSame('INV-2027-00001', $this->issued()['number']);
    }

    public function test_payments_update_the_balance_and_status(): void
    {
        $id = $this->issued()['id'];
        $this->pay($id, '100')->assertOk()->assertJsonPath('data.status', 'partially_paid')->assertJsonPath('data.balance', '126.00');
        $this->pay($id, '126.01')->assertUnprocessable()->assertJsonPath('code', 'overpayment');
        $this->pay($id, '126')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.balance', '0.00');
    }

    public function test_a_double_click_records_one_payment(): void
    {
        $id = $this->issued()['id'];
        $key = (string) Str::uuid();
        $this->pay($id, '50', $key)->assertOk();
        $this->pay($id, '50', $key)->assertOk()->assertJsonPath('data.paid_total', '50.00')->assertJsonCount(1, 'data.payments');
    }

    public function test_an_issued_invoice_is_locked(): void
    {
        $invoice = $this->issued();
        $this->putJson("/api/v1/invoices/{$invoice['id']}", ['customer_id' => $invoice['customer_id'], 'items' => [['description' => 'x', 'quantity' => '1', 'unit_price' => '1']]])->assertConflict();
        $this->pay($invoice['id'], '10');
        $this->postJson("/api/v1/invoices/{$invoice['id']}/void", ['reason' => 'mistake'])->assertConflict()->assertJsonPath('code', 'has_payments');
    }

    public function test_an_overdue_invoice_is_flagged(): void
    {
        $id = $this->issued()['id'];
        $this->getJson("/api/v1/invoices/$id")->assertJsonPath('data.is_overdue', false);
        $this->travel(31)->days();
        $this->getJson("/api/v1/invoices/$id")->assertJsonPath('data.is_overdue', true);
        $this->getJson('/api/v1/invoices?overdue=1')->assertJsonPath('meta.total', 1);
    }

    public function test_the_pdf_downloads(): void
    {
        $response = $this->get('/api/v1/invoices/'.$this->issued()['id'].'/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_preview_matches_what_is_saved(): void
    {
        $items = [['description' => 'a', 'quantity' => '1.5', 'unit_price' => '33.33', 'discount_percent' => '7.5']];
        $preview = $this->postJson('/api/v1/invoices/preview', ['items' => $items])->assertOk()->json('data.total');
        $this->postJson('/api/v1/invoices', ['customer_id' => $this->customer()->id, 'items' => $items])->assertCreated()->assertJsonPath('data.total', $preview);
    }
}
