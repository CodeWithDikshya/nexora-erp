<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/** exists / unique rules that only ever look inside the current organization. */
final class TenantRule
{
    public static function exists(string $table, bool $softDeletes = false): Exists
    {
        $rule = Rule::exists($table, 'id')->where('organization_id', app(Tenant::class)->id());

        return $softDeletes ? $rule->whereNull('deleted_at') : $rule;
    }

    public static function unique(string $table, string $column, mixed $ignore = null): Unique
    {
        return Rule::unique($table, $column)->where('organization_id', app(Tenant::class)->id())->ignore($ignore);
    }
}
