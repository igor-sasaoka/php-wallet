<?php

namespace App\Exceptions;

use Exception;

class InsufficientFundsException extends Exception
{
    public function __construct(
        public readonly int $required,
        public readonly int $available
    ) {
        parent::__construct(
            "Saldo insuficiente. Necessário: {$required} centavos, Disponível: {$available} centavos"
        );
    }
}