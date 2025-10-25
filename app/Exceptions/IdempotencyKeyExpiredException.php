<?php

namespace App\Exceptions;

use Exception;

class IdempotencyKeyExpiredException extends Exception
{
    public function __construct(string $key = '')
    {
        parent::__construct(
            "Idempotency key '{$key}' has expired and cannot be replayed."
        );
    }
}