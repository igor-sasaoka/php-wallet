<?php

namespace App\Repositories;

use App\Models\LedgerEntry;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LedgerEntryRepository implements LedgerEntryRepositoryInterface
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

    /**
     * Get recent ledger entries for an account with relations.
     *
     * @param int $accountId
     * @param int $limit
     * @param array $with
     * @return Collection
     */
    public function getRecentByAccount(int $accountId, int $limit = 10, array $with = []): Collection
    {
        $query = LedgerEntry::where('account_id', $accountId)
            ->with($with)
            ->latest()
            ->take($limit);

        return $query->get();
    }

    /**
     * Get paginated ledger entries for an account with relations.
     *
     * @param int $accountId
     * @param int $perPage
     * @param array $with
     * @return LengthAwarePaginator
     */
    public function getPaginatedByAccount(int $accountId, int $perPage = 15, array $with = []): LengthAwarePaginator
    {
        $query = LedgerEntry::where('account_id', $accountId)
            ->with($with)
            ->latest();

        return $query->paginate($perPage);
    }

    /**
     * Find a ledger entry by transaction ID for a specific account.
     *
     * @param int $accountId
     * @param int $transactionId
     * @return LedgerEntry|null
     */
    public function findByTransactionId(int $accountId, int $transactionId): ?LedgerEntry
    {
        return LedgerEntry::where('account_id', $accountId)
            ->whereHas('transaction', function ($query) use ($transactionId) {
                $query->where('id', $transactionId);
            })
            ->first();
    }
}