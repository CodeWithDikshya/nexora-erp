<?php

namespace Tests;

use App\Enums\RoleKey;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OrganizationProvisioner;
use App\Support\Tenant;
use Closure;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RoleSeeder::class;

    protected Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Accept', 'application/json');
        $this->org = $this->makeOrganization();
    }

    protected function makeOrganization(string $name = 'Acme'): Organization
    {
        $plan = SubscriptionPlan::firstOrCreate(['name' => 'Test'], ['monthly_price' => 0]);

        return app(OrganizationProvisioner::class)->create([
            'name' => $name, 'currency' => 'NPR', 'timezone' => 'Asia/Kathmandu', 'subscription_plan_id' => $plan->id,
            'admin_name' => "$name Admin", 'admin_email' => Str::slug($name).'@example.test', 'admin_password' => 'Password123',
        ]);
    }

    protected function user(RoleKey $role, ?Organization $org = null): User
    {
        $user = User::create(['name' => $role->label(), 'email' => Str::random(12).'@example.test', 'password' => 'Password123']);
        Membership::create(['organization_id' => ($org ?? $this->org)->id, 'user_id' => $user->id])->roles()->sync([Role::firstWhere('key', $role->value)->id]);

        return $user->refresh();
    }

    /** Send the next requests as this user, inside this organization. */
    protected function as(User $user, ?Organization $org = null): static
    {
        app(Tenant::class)->leave();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
        $this->withHeader('X-Organization-Id', (string) ($org ?? $this->org)->id);

        return $this;
    }

    protected function asRole(RoleKey $role): static
    {
        return $this->as($this->user($role));
    }

    /** Run code inside an organization, for arranging data and checking results. */
    protected function within(Closure $callback, ?Organization $org = null): mixed
    {
        return app(Tenant::class)->run($org ?? $this->org, $callback);
    }

    protected function employee(?User $user = null, array $extra = [], ?Organization $org = null): Employee
    {
        return $this->within(fn () => Employee::create(['employee_code' => 'E'.Str::random(6), 'first_name' => 'Test', 'last_name' => 'Person', 'joining_date' => '2024-01-01', 'user_id' => $user?->id, ...$extra])->refresh(), $org);
    }

    protected function product(array $extra = [], ?Organization $org = null): Product
    {
        return $this->within(fn () => Product::create(['sku' => 'SKU-'.Str::random(6), 'name' => 'Widget', 'purchase_price' => '60', 'selling_price' => '100', 'tax_rate_id' => TaxRate::firstWhere('rate', 13)->id, ...$extra])->refresh(), $org);
    }

    protected function warehouse(?Organization $org = null): Warehouse
    {
        return $this->within(fn () => Warehouse::firstOrFail(), $org);
    }

    protected function customer(?Organization $org = null): Customer
    {
        return $this->within(fn () => Customer::create(['name' => 'Buyer']), $org);
    }

    protected function supplier(?Organization $org = null): Supplier
    {
        return $this->within(fn () => Supplier::create(['name' => 'Seller']), $org);
    }

    protected function stock(Product $product, string $quantity): void
    {
        $this->asRole(RoleKey::InventoryManager)->postJson('/api/v1/stock/adjustments', [
            'product_id' => $product->id, 'warehouse_id' => $this->warehouse()->id, 'quantity_change' => $quantity, 'reason' => 'opening_stock',
        ])->assertCreated();
    }
}
