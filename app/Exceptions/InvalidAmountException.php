<?php

namespace App\Exceptions;

use Exception;

class InvalidAmountException extends Exception
{
    public function __construct(string $message = 'Valor inválido')
    {
        parent::__construct($message);
    }
}