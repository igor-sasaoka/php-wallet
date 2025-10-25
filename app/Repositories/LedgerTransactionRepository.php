<?php

namespace App\Repositories;

use App\Models\LedgerTransaction;
use Illuminate\Support\Collection;

class LedgerTransactionRepository implements LedgerTransactionRepositoryInterface
{
    /**
     * Create a new ledger transaction.
     *
     * @param string $type
     * @param array|null $metadata
     * @return LedgerTransaction
     */
    public function create(string $type, ?array $metadata = null): LedgerTransaction
    {
        return LedgerTransaction::create([
            'type' => $type,
            'metadata' => $metadata,
        ]);
    }
}