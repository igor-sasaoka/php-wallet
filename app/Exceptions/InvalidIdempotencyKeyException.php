<?php

namespace App\Exceptions;

use Exception;

class InvalidIdempotencyKeyException extends Exception
{
    public function __construct(string $key = '')
    {
        parent::__construct(
            "Invalid idempotency key format: '{$key}'. Must be a valid UUID v4."
        );
    }
}