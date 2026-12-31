<?php

namespace Tests\Unit;

use App\Models\PayrollRuleSet;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\SalaryStructureItem;
use App\Services\PayslipCalculator;
use Tests\TestCase;

class PayslipCalculatorTest extends TestCase
{
    private function calculate(string $basic, array $time = [], array $components = [], array $brackets = [['up_to' => null, 'rate' => '0']]): array
    {
        $structure = new SalaryStructure(['basic_salary' => $basic]);
        $structure->setRelation('items', collect($components)->map(function ($c) {
            [$name, $type, $calculation, $value, $taxed] = $c;

            return (new SalaryStructureItem(['value' => $value]))->setRelation('component', new SalaryComponent(['name' => $name, 'type' => $type, 'calculation' => $calculation, 'affects_taxable_income' => $taxed]));
        }));
        $rules = new PayrollRuleSet(['name' => 'Test', 'effective_from' => '2026-01-01', 'overtime_multiplier' => '1.5', 'tax_brackets' => $brackets]);

        return (new PayslipCalculator)->calculate($structure, ['working_days' => 20, 'unpaid_days' => 0, 'overtime_minutes' => 0, 'standard_minutes' => 480, ...$time], $rules);
    }

    public function test_unpaid_days_reduce_pay_in_proportion(): void
    {
        $this->assertSame('45000.00', $this->calculate('50000', ['unpaid_days' => 2])['gross_pay']);
    }

    public function test_overtime_uses_the_configured_multiplier(): void
    {
        // 48,000 over 20 days of 8 hours is 300 an hour. Two hours at 1.5 is 900.
        $this->assertSame('48900.00', $this->calculate('48000', ['overtime_minutes' => 120])['gross_pay']);
    }

    public function test_tax_is_worked_out_band_by_band(): void
    {
        $brackets = [['up_to' => '1000000', 'rate' => '1'], ['up_to' => '1500000', 'rate' => '10'], ['up_to' => '2500000', 'rate' => '20'], ['up_to' => null, 'rate' => '27']];
        $result = $this->calculate('150000', brackets: $brackets);

        // 1,800,000 a year: 10,000 + 50,000 + 60,000 = 120,000, so 10,000 a month.
        $this->assertSame('120000.00', $result['calculation']['annual_tax']);
        $this->assertSame('10000.00', $result['tax']);
        $this->assertSame('140000.00', $result['net_pay']);
        $this->assertCount(3, $result['calculation']['tax_bands']);
    }

    public function test_pre_tax_deductions_lower_taxable_income(): void
    {
        $result = $this->calculate('100000', components: [['Fund', 'deduction', 'percent_of_basic', '10', true], ['Meals', 'allowance', 'fixed', '5000', false]], brackets: [['up_to' => null, 'rate' => '10']]);

        $this->assertSame('90000.00', $result['calculation']['monthly_taxable']);
        $this->assertSame('105000.00', $result['gross_pay']);
        $this->assertSame('86000.00', $result['net_pay']); // 105,000 less 10,000 fund less 9,000 tax
    }
}
