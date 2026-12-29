<?php

namespace App\Providers;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

/**
 * Schema helpers that keep tenant isolation in the database itself.
 *
 * Every organization-owned table exposes a unique (organization_id, id) pair and
 * every reference between those tables is a composite foreign key. MySQL therefore
 * refuses a row in organization A that points at a row in organization B, even if
 * application code has a bug.
 */
class DatabaseMacroServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Blueprint::macro('tenant', function (): void {
            /** @var Blueprint $this */
            $this->foreignId('organization_id')->constrained()->restrictOnDelete();
            $this->unique(['organization_id', 'id'], $this->getTable().'_tenant_unique');
        });

        Blueprint::macro('tenantRef', function (string $column, string $references, bool $nullable = false, string $onDelete = 'restrict'): void {
            /** @var Blueprint $this */
            $definition = $this->unsignedBigInteger($column);
            if ($nullable) {
                $definition->nullable();
            }
            $this->foreign(['organization_id', $column], $this->getTable().'_'.$column.'_fk')
                ->references(['organization_id', 'id'])->on($references)->onDelete($onDelete);
        });
    }
}
