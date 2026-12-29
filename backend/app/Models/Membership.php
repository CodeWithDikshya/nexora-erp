<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A user's place in one organization, and the roles they hold there. */
class Membership extends Model
{
    protected $table = 'organization_user';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'membership_roles');
    }

    /** @return list<string> */
    public function permissionKeys(): array
    {
        $this->loadMissing('roles.permissions');

        return $this->roles->flatMap->permissions->pluck('key')->unique()->values()->all();
    }
}
