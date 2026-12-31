<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionKey;
use App\Enums\RoleKey;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/** Copies the roles and permissions defined in code into the database. Safe to run on every deploy. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionKey::cases() as $permission) {
            Permission::firstOrCreate(['key' => $permission->value]);
        }
        Permission::whereNotIn('key', array_column(PermissionKey::cases(), 'value'))->delete();
        $ids = Permission::pluck('id', 'key');

        foreach (RoleKey::cases() as $role) {
            Role::updateOrCreate(['key' => $role->value], ['name' => $role->label(), 'description' => $role->description()])
                ->permissions()->sync(array_map(fn (PermissionKey $p) => $ids[$p->value], $role->permissions()));
        }
    }
}
