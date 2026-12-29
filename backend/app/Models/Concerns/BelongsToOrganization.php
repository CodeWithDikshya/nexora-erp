<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Limits every query to the current organization and stamps new rows with it.
 * With no organization selected, a query fails instead of returning everything.
 */
trait BelongsToOrganization
{
    protected static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query) {
            $query->where($query->getModel()->getTable().'.organization_id', app(Tenant::class)->id());
        });

        static::creating(function (Model $model) {
            $model->setAttribute('organization_id', app(Tenant::class)->id());
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
