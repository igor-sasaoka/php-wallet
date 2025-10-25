<?php

namespace App\Repositories;

use App\Models\LedgerEntry;
use Illuminate\Support\Collection;

class LedgerEntryRepository
{
    /**
     * Create multiple ledger entries for a transaction.
     *
     * @param int $transactionId
     * @param array $entries Array of ['account_id' => int, 'amount' => int]
     * @return Collection
     */
    public function createForTransaction(int $transactionId, array $entries): Collection
    {
        $created = collect();

        foreach ($entries as $entry) {
            $created->push(LedgerEntry::create([
                'transaction_id' => $transactionId,
                'account_id' => $entry['account_id'],
                'amount' => $entry['amount'],
            ]));
        }

        return $created;
    }

    /**
     * Get ledger entries for an account.
     *
     * @param int $accountId
     * @param int|null $limit
     * @return Collection
     */
    public function getByAccount(int $accountId, ?int $limit = 50): Collection
    {
        $query = LedgerEntry::where('account_id', $accountId)
            ->with('transaction')
            ->latest();

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }
}