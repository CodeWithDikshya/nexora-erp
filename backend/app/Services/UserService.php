<?php

namespace App\Services;

use App\Enums\RoleKey;
use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function __construct(private readonly Tenant $tenant, private readonly AuditLogger $audit) {}

    /** @param array{name: string, email: string, password: string, roles: list<string>, employee_id?: ?int} $data */
    public function create(array $data): Membership
    {
        return DB::transaction(function () use ($data) {
            $org = Organization::with('subscription.plan')->lockForUpdate()->findOrFail($this->tenant->id());
            $limit = $org->subscription?->plan->max_users;
            if ($limit !== null && $org->memberships()->where('is_active', true)->count() >= $limit) {
                throw new BusinessRuleException("Your plan allows {$limit} users.", 'plan_limit');
            }

            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $membership = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id]);
            $membership->roles()->sync(Role::whereIn('key', $data['roles'])->pluck('id'));
            if ($id = $data['employee_id'] ?? null) {
                Employee::findOrFail($id)->update(['user_id' => $user->id]);
            }
            $this->audit->record('user.created', $user, ['email' => $user->email, 'roles' => $data['roles']]);

            return $membership;
        });
    }

    /** @param array{roles: list<string>, is_active: bool} $data */
    public function update(Membership $membership, array $data): Membership
    {
        return DB::transaction(function () use ($membership, $data) {
            Organization::lockForUpdate()->findOrFail($this->tenant->id());
            $before = $membership->roles->pluck('key')->sort()->values()->all();
            $wasActive = $membership->is_active;
            $membership->update(['is_active' => $data['is_active']]);
            $membership->roles()->sync(Role::whereIn('key', $data['roles'])->pluck('id'));

            $admins = Membership::where('organization_id', $this->tenant->id())->where('is_active', true)
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->whereHas('roles', fn ($q) => $q->where('key', RoleKey::OrganizationAdmin->value))->exists();
            if (! $admins) {
                throw new BusinessRuleException('An organization needs at least one active admin.', 'last_admin');
            }

            $after = collect($data['roles'])->sort()->values()->all();
            if ($before !== $after) {
                $this->audit->record('user.roles_changed', $membership->user, ['roles' => ['from' => $before, 'to' => $after]]);
            }
            if ($wasActive !== $data['is_active']) {
                $this->audit->record($data['is_active'] ? 'user.reactivated' : 'user.deactivated', $membership->user);
            }

            return $membership->load('roles');
        });
    }
}
