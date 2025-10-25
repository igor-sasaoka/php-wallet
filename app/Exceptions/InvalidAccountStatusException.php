<?php

namespace App\Exceptions;

use Exception;

class InvalidAccountStatusException extends Exception
{
    public function __construct(string $message = 'Status da conta inválido')
    {
        parent::__construct($message);
    }
}