<?php

namespace App\Services;

use App\Enums\RoleKey;
use App\Models\ExpenseCategory;
use App\Models\LeaveType;
use App\Models\Organization;
use App\Models\PayrollRuleSet;
use App\Models\SalaryComponent;
use App\Models\Subscription;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Models\WorkSchedule;
use App\Support\Tenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates an organization that is usable straight away: settings, defaults and a first admin. */
class OrganizationProvisioner
{
    public function __construct(private readonly Tenant $tenant, private readonly UserService $users) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Organization
    {
        return DB::transaction(function () use ($data) {
            $org = Organization::create([
                ...Arr::only($data, ['name', 'email', 'phone', 'address', 'currency', 'timezone', 'tax_number']),
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
            ]);
            Subscription::create(['organization_id' => $org->id, 'subscription_plan_id' => $data['subscription_plan_id'], 'starts_at' => now()->toDateString()]);

            $this->tenant->run($org, function () use ($data) {
                $this->defaults();
                $this->users->create([
                    'name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password'],
                    'roles' => [RoleKey::OrganizationAdmin->value],
                ]);
            });

            return $org->refresh();
        });
    }

    /** Starting values an admin can edit. Tax rates are examples, not advice. */
    private function defaults(): void
    {
        WorkSchedule::create(['working_days' => [0, 1, 2, 3, 4, 5]]);
        TaxRate::create(['name' => 'VAT 13%', 'rate' => '13']);
        TaxRate::create(['name' => 'Zero rated', 'rate' => '0']);
        Warehouse::create(['name' => 'Main warehouse', 'code' => 'MAIN']);
        foreach (['Annual leave' => [18, true], 'Sick leave' => [12, true], 'Unpaid leave' => [0, false]] as $name => [$days, $paid]) {
            LeaveType::create(['name' => $name, 'days_per_year' => $days, 'is_paid' => $paid]);
        }
        foreach (['Rent', 'Utilities', 'Travel', 'Office supplies', 'Marketing'] as $name) {
            ExpenseCategory::create(['name' => $name]);
        }
        SalaryComponent::create(['name' => 'Dearness allowance', 'type' => 'allowance', 'calculation' => 'fixed']);
        SalaryComponent::create(['name' => 'Provident fund', 'type' => 'deduction', 'calculation' => 'percent_of_basic']);
        PayrollRuleSet::create([
            'name' => 'Starter rules', 'effective_from' => '2020-01-01', 'overtime_multiplier' => '1.5', 'deduct_absence' => true,
            'tax_brackets' => [['up_to' => null, 'rate' => '0']],
        ]);
    }
}
