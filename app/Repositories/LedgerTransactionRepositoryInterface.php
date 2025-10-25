<?php

namespace App\Repositories;

use App\Models\LedgerTransaction;

interface LedgerTransactionRepositoryInterface
{
    /**
     * Create a new ledger transaction.
     *
     * @param string $type
     * @param array|null $metadata
     * @return LedgerTransaction
     */
    public function create(string $type, ?array $metadata = null): LedgerTransaction;
}