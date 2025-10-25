<?php

namespace App\Exceptions;

use Exception;

class AccountNotFoundException extends Exception
{
    public function __construct(string $message = 'Conta não encontrada')
    {
        parent::__construct($message);
    }
}