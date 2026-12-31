<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    /** @return array<string, array{RoleKey, list<string>, list<string>}> */
    public static function roles(): array
    {
        return [
            'hr' => [RoleKey::HrManager, ['employees', 'attendance', 'payrolls', 'leave/requests', 'reports/employees'], ['invoices', 'products', 'purchase-orders', 'expenses', 'audit-logs', 'users', 'settings/organization', 'reports/revenue']],
            'inventory' => [RoleKey::InventoryManager, ['products', 'purchase-orders', 'suppliers', 'stock/movements'], ['employees', 'invoices', 'payrolls', 'expenses', 'users', 'reports/revenue']],
            'accountant' => [RoleKey::Accountant, ['invoices', 'expenses', 'payrolls', 'reports/revenue'], ['employees', 'users', 'attendance', 'reports/employees']],
            'sales' => [RoleKey::SalesManager, ['customers', 'sales-orders', 'invoices', 'products'], ['employees', 'expenses', 'purchase-orders', 'payrolls']],
            'employee' => [RoleKey::Employee, ['notifications', 'dashboard', 'leave-types', 'payslips/mine'], ['employees', 'products', 'invoices', 'payrolls', 'expenses', 'audit-logs', 'users', 'leave/requests', 'attendance']],
        ];
    }

    #[DataProvider('roles')]
    public function test_each_role_reaches_only_its_own_areas(RoleKey $role, array $allowed, array $refused): void
    {
        $this->asRole($role);
        foreach ($allowed as $uri) {
            $this->getJson("/api/v1/$uri")->assertOk();
        }
        foreach ($refused as $uri) {
            $this->getJson("/api/v1/$uri")->assertForbidden();
        }
    }

    public function test_every_route_that_changes_data_requires_sign_in(): void
    {
        $public = ['api/v1/auth/login', 'api/v1/auth/forgot-password', 'api/v1/auth/reset-password'];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1') && ! in_array($route->uri(), $public, true)) {
                $this->assertContains('auth:sanctum', $route->gatherMiddleware(), $route->uri());
            }
        }
    }

    public function test_an_accountant_cannot_open_other_peoples_payslips(): void
    {
        $this->asRole(RoleKey::Accountant)->getJson('/api/v1/payrolls/1/payslips')->assertNotFound();
    }

    public function test_the_last_admin_cannot_be_removed(): void
    {
        $admin = User::firstWhere('email', 'acme@example.test');
        $member = $admin->memberships()->first();
        $this->as($admin)->putJson("/api/v1/users/{$member->id}", ['roles' => ['employee'], 'is_active' => true])->assertConflict()->assertJsonPath('code', 'last_admin');
        $this->assertSame(['organization_admin'], $member->roles()->pluck('key')->all());
    }

    public function test_role_changes_are_audited_and_audit_records_cannot_be_changed(): void
    {
        $admin = User::firstWhere('email', 'acme@example.test');
        $member = $this->user(RoleKey::Employee)->memberships()->first();
        $this->as($admin)->putJson("/api/v1/users/{$member->id}", ['roles' => ['accountant'], 'is_active' => true])->assertOk();

        $log = AuditLog::firstWhere('action', 'user.roles_changed');
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEquals(['from' => ['employee'], 'to' => ['accountant']], $log->changes['roles']);
        $this->expectException(LogicException::class);
        $log->update(['action' => 'nothing']);
    }

    public function test_only_the_platform_owner_reaches_the_platform_area(): void
    {
        $this->asRole(RoleKey::OrganizationAdmin)->getJson('/api/v1/platform/organizations')->assertForbidden();

        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'Password123']);
        $owner->forceFill(['is_platform_admin' => true])->save();
        $this->as($owner->refresh())->getJson('/api/v1/platform/organizations')->assertOk();
        $this->getJson('/api/v1/invoices')->assertForbidden(); // no way into business records
    }

    public function test_a_plan_limits_the_number_of_users(): void
    {
        $this->org->subscription->plan->update(['max_users' => 1]);
        $this->as(User::firstWhere('email', 'acme@example.test'))->postJson('/api/v1/users', ['name' => 'New', 'email' => 'new@example.test', 'password' => 'Password123', 'roles' => ['employee']])
            ->assertConflict()->assertJsonPath('code', 'plan_limit');
    }
}
