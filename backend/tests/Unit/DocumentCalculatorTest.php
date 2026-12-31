<?php

namespace Tests\Unit;

use App\Support\DocumentCalculator;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class DocumentCalculatorTest extends TestCase
{
    public function test_it_applies_discount_before_tax(): void
    {
        $result = DocumentCalculator::calculate([['quantity' => '3', 'unit_price' => '100.00', 'discount_percent' => '10', 'tax_percent' => '13']]);

        $this->assertSame(['300.00', '30.00', '35.10', '305.10'], [$result['subtotal'], $result['discount_total'], $result['tax_total'], $result['total']]);
    }

    public function test_printed_lines_always_add_up_to_the_total(): void
    {
        $result = DocumentCalculator::calculate(array_fill(0, 7, ['quantity' => '1.333', 'unit_price' => '9.99', 'tax_percent' => '13']));

        $this->assertSame($result['total'], Money::sum(array_column($result['lines'], 'line_total')));
    }

    public function test_it_has_no_binary_rounding_error(): void
    {
        // 0.1 + 0.2 is 0.30000000000000004 in floating point, and 1.005 rounds down to 1.00.
        $this->assertSame('0.30', Money::sum(['0.1', '0.2']));
        $this->assertSame('1.01', Money::round('1.005'));
    }

    public function test_amounts_are_grouped_the_way_the_web_app_shows_them(): void
    {
        $this->assertSame(['12,34,567.50', '999.00', '-1,000.00', '1,00,000.00'], array_map(Money::display(...), ['1234567.5', '999', '-1000', '100000']));
    }
}
