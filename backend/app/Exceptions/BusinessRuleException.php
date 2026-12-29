<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/** A valid request that the current state of the data does not allow. */
class BusinessRuleException extends Exception
{
    public function __construct(string $message, private readonly string $rule = 'business_rule', private readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return false;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->rule], $this->status);
    }
}
