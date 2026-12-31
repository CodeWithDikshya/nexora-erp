<?php

namespace App\Support;

use App\Exceptions\BusinessRuleException;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

final class Status
{
    /** Stop unless the record is in one of the allowed states. Call with the row locked. */
    public static function require(Model $record, string $action, BackedEnum ...$allowed): void
    {
        $status = $record->getAttribute('status');
        if (! in_array($status, $allowed, true)) {
            $now = str_replace('_', ' ', (string) $status->value);
            throw new BusinessRuleException("Cannot {$action} while the status is {$now}.", 'invalid_status');
        }
    }
}
