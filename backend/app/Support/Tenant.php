<?php

namespace App\Support;

use App\Enums\Permission;
use App\Exceptions\MissingTenantException;
use App\Models\Employee;
use App\Models\Membership;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Closure;

/** The organization the current request or command is working in. */
class Tenant
{
    private ?Organization $organization = null;

    private ?Membership $membership = null;

    /** @var array<string, true> */
    private array $permissions = [];

    private Employee|false|null $employee = null;

    public function enter(Organization $organization, ?Membership $membership = null): void
    {
        $this->organization = $organization;
        $this->membership = $membership;
        $this->permissions = $membership ? array_fill_keys($membership->permissionKeys(), true) : [];
        $this->employee = null;
    }

    public function leave(): void
    {
        $this->organization = $this->membership = $this->employee = null;
        $this->permissions = [];
    }

    /** Run code inside an organization without a signed-in member, e.g. from a command or seeder. */
    public function run(Organization $organization, Closure $callback): mixed
    {
        [$org, $membership, $permissions, $employee] = [$this->organization, $this->membership, $this->permissions, $this->employee];
        $this->enter($organization);

        try {
            return $callback();
        } finally {
            [$this->organization, $this->membership, $this->permissions, $this->employee] = [$org, $membership, $permissions, $employee];
        }
    }

    public function active(): bool
    {
        return $this->organization !== null;
    }

    public function organization(): Organization
    {
        return $this->organization ?? throw new MissingTenantException;
    }

    public function id(): int
    {
        return $this->organization()->id;
    }

    public function can(Permission $permission): bool
    {
        return isset($this->permissions[$permission->value]);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return array_keys($this->permissions);
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->membership?->roles->pluck('key')->all() ?? [];
    }

    /** The signed-in user's own employee record in this organization, if there is one. */
    public function employee(): ?Employee
    {
        $this->employee ??= $this->membership
            ? (Employee::where('user_id', $this->membership->user_id)->first() ?? false)
            : false;

        return $this->employee ?: null;
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->organization()->timezone);
    }

    public function today(): string
    {
        return $this->now()->toDateString();
    }
}
