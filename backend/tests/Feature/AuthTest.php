<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_a_user_can_sign_in_and_out(): void
    {
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/api/v1/auth/login', ['email' => 'acme@example.test', 'password' => 'Password123'])->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.organization.name', 'Acme')->assertJsonPath('data.organization.roles', ['organization_admin']);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_wrong_password_is_refused_and_attempts_are_limited(): void
    {
        $this->withHeader('Origin', 'http://localhost:5173');
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/v1/auth/login', ['email' => 'acme@example.test', 'password' => 'nope'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'acme@example.test', 'password' => 'Password123'])->assertTooManyRequests();
    }

    public function test_a_deactivated_account_loses_access_at_once(): void
    {
        $user = $this->user(RoleKey::Accountant);
        $this->as($user)->getJson('/api/v1/invoices')->assertOk();
        $user->forceFill(['is_active' => false])->save();
        $this->as($user)->getJson('/api/v1/invoices')->assertUnauthorized();
    }

    public function test_a_suspended_organization_cannot_be_used(): void
    {
        $user = $this->user(RoleKey::Accountant);
        $this->org->update(['status' => 'suspended']);
        $this->as($user)->getJson('/api/v1/invoices')->assertForbidden();
    }

    public function test_roles_apply_per_organization(): void
    {
        $other = $this->makeOrganization('Other');
        $user = $this->user(RoleKey::Accountant);
        Membership::create(['organization_id' => $other->id, 'user_id' => $user->id])->roles()->sync([Role::firstWhere('key', 'employee')->id]);

        $this->as($user, $this->org)->getJson('/api/v1/invoices')->assertOk();
        $this->as($user, $other)->getJson('/api/v1/invoices')->assertForbidden();
    }

    public function test_a_new_server_gets_its_first_admin_from_the_command_line(): void
    {
        $question = 'Password (at least 10 characters, with a letter and a number)';
        $this->artisan('platform:create-admin')->expectsQuestion('Name', 'Owner')->expectsQuestion('Email', 'owner@example.test')->expectsQuestion($question, 'short')->assertFailed();
        $this->artisan('platform:create-admin')->expectsQuestion('Name', 'Owner')->expectsQuestion('Email', 'owner@example.test')->expectsQuestion($question, 'LongEnough1')->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'owner@example.test', 'is_platform_admin' => true]);
    }

    public function test_a_forgotten_password_can_be_reset_without_revealing_who_has_an_account(): void
    {
        Notification::fake();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'acme@example.test'])->assertOk()->json();
        $this->assertSame($known, $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->json());

        $user = User::firstWhere('email', 'acme@example.test');
        $token = '';
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $body = ['token' => $token, 'email' => $user->email, 'password' => 'NewPassword9', 'password_confirmation' => 'NewPassword9'];
        $this->postJson('/api/v1/auth/reset-password', $body)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $body)->assertUnprocessable(); // a link works once
        $this->assertTrue(Hash::check('NewPassword9', $user->fresh()->password));
    }
}
