<?php

namespace App\Support;

/**
 * Prices the lines of a purchase order, sales order or invoice.
 *
 * Each line is rounded once, then the rounded lines are added, so the printed
 * lines always add up to the printed totals.
 */
final class DocumentCalculator
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{lines: list<array<string, mixed>>, subtotal: string, discount_total: string, tax_total: string, total: string}
     */
    public static function calculate(array $lines): array
    {
        $priced = [];
        $gross = [];
        foreach ($lines as $line) {
            $amount = Money::round(Money::of($line['quantity'])->multipliedBy(Money::of($line['unit_price'])));
            $discount = Money::percent($amount, $line['discount_percent'] ?? 0);
            $net = Money::of($amount)->minus($discount);
            $tax = Money::percent($net, $line['tax_percent'] ?? 0);
            $gross[] = $amount;
            $priced[] = [...$line, 'discount_amount' => $discount, 'tax_amount' => $tax, 'line_total' => Money::round($net->plus($tax))];
        }

        return [
            'lines' => $priced,
            'subtotal' => Money::sum($gross),
            'discount_total' => Money::sum(array_column($priced, 'discount_amount')),
            'tax_total' => Money::sum(array_column($priced, 'tax_amount')),
            'total' => Money::sum(array_column($priced, 'line_total')),
        ];
    }
}
