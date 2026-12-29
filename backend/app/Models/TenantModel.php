<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for organization-owned records. Mass assignment is open because controllers
 * and services only ever pass validated() data or values they computed themselves;
 * organization_id is always overwritten by the trait.
 */
abstract class TenantModel extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id', 'organization_id'];
}
