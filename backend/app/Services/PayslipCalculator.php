<?php

namespace App\Services;

use App\Models\PayrollRuleSet;
use App\Models\SalaryStructure;
use App\Support\Money;
use Brick\Math\RoundingMode;

/**
 * Turns a salary, the days worked and a rule set into payslip lines.
 *
 * It has no database access, so every rule can be unit tested, and the returned
 * "calculation" is stored on the payslip as the record of how each figure was reached.
 */
class PayslipCalculator
{
    /**
     * @param  array{working_days: int, unpaid_days: int, overtime_minutes: int, standard_minutes: int}  $time
     * @return array{items: list<array{type: string, name: string, amount: string}>, gross_pay: string, total_deductions: string, tax: string, net_pay: string, calculation: array<string, mixed>}
     */
    public function calculate(SalaryStructure $structure, array $time, PayrollRuleSet $rules): array
    {
        $basic = Money::of($structure->basic_salary);
        $paidDays = $time['working_days'] - $time['unpaid_days'];
        $prorate = fn (string $amount): string => $time['working_days'] > 0 ? Money::share($amount, $paidDays, $time['working_days']) : '0.00';

        $earnedBasic = $prorate((string) $basic);
        $items = [['type' => 'earning', 'name' => 'Basic salary', 'amount' => $earnedBasic]];
        $taxable = Money::of($earnedBasic);

        foreach ($structure->items as $item) {
            $component = $item->component;
            $isAllowance = $component->type === 'allowance';
            $full = $component->calculation === 'percent_of_basic' ? Money::percent($basic, $item->value) : (string) $item->value;
            // Percentages follow the salary actually earned; fixed deductions are taken in full.
            $amount = $isAllowance || $component->calculation === 'percent_of_basic' ? $prorate($full) : Money::round($full);
            $items[] = ['type' => $isAllowance ? 'earning' : 'deduction', 'name' => $component->name, 'amount' => $amount];
            if ($component->affects_taxable_income) {
                $taxable = $isAllowance ? $taxable->plus($amount) : $taxable->minus($amount);
            }
        }

        if ($time['overtime_minutes'] > 0 && $time['working_days'] > 0 && $time['standard_minutes'] > 0) {
            $overtime = Money::round($basic->multipliedBy($time['overtime_minutes'])->multipliedBy($rules->overtime_multiplier)
                ->dividedBy($time['working_days'] * $time['standard_minutes'], 10, RoundingMode::HalfUp));
            $items[] = ['type' => 'earning', 'name' => 'Overtime', 'amount' => $overtime];
            $taxable = $taxable->plus($overtime);
        }

        $annual = $taxable->isNegative() ? Money::of(0) : $taxable->multipliedBy(12);
        [$annualTax, $bands] = $this->annualTax((string) $annual, $rules->tax_brackets);
        $tax = Money::round(Money::of($annualTax)->dividedBy(12, 10, RoundingMode::HalfUp));
        if (Money::of($tax)->isPositive()) {
            $items[] = ['type' => 'tax', 'name' => 'Income tax', 'amount' => $tax];
        }

        $sum = fn (string $type) => Money::sum(array_column(array_filter($items, fn ($i) => $i['type'] === $type), 'amount'));
        $gross = $sum('earning');
        $deductions = $sum('deduction');

        return [
            'items' => $items,
            'gross_pay' => $gross,
            'total_deductions' => $deductions,
            'tax' => $tax,
            'net_pay' => Money::round(Money::of($gross)->minus($deductions)->minus($tax)),
            'calculation' => [
                ...$time,
                'paid_days' => $paidDays,
                'overtime_multiplier' => $rules->overtime_multiplier,
                'rule_set' => ['name' => $rules->name, 'effective_from' => $rules->effective_from->toDateString()],
                'monthly_taxable' => Money::round($taxable),
                'annual_taxable' => Money::round($annual),
                'annual_tax' => $annualTax,
                'tax_bands' => $bands,
            ],
        ];
    }

    /**
     * @param  list<array{up_to: ?string, rate: string}>  $brackets
     * @return array{string, list<array{from: string, to: ?string, rate: string, taxed: string, tax: string}>}
     */
    private function annualTax(string $income, array $brackets): array
    {
        $income = Money::of($income);
        $from = Money::of(0);
        $bands = [];
        foreach ($brackets as $bracket) {
            $to = $bracket['up_to'] === null ? null : Money::of($bracket['up_to']);
            $top = $to === null || $income->isLessThan($to) ? $income : $to;
            if ($top->isGreaterThan($from)) {
                $taxed = $top->minus($from);
                $bands[] = ['from' => Money::round($from), 'to' => $to ? Money::round($to) : null, 'rate' => (string) $bracket['rate'], 'taxed' => Money::round($taxed), 'tax' => Money::percent($taxed, $bracket['rate'])];
            }
            if ($to === null || $income->isLessThanOrEqualTo($to)) {
                break;
            }
            $from = $to;
        }

        return [Money::sum(array_column($bands, 'tax')), $bands];
    }
}
