<?php

namespace App\Exceptions;

use Exception;

class LedgerImbalanceException extends Exception
{
    public function __construct(string $message = 'Transação de razão desbalanceada')
    {
        parent::__construct($message);
    }
}