<?php

namespace App\Exceptions;

use LogicException;

/** Raised when organization-owned data is queried with no organization selected. */
class MissingTenantException extends LogicException
{
    public function __construct()
    {
        parent::__construct('No organization is active. Refusing to query organization-owned data.');
    }
}
