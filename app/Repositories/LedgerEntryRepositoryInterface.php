<?php

namespace App\Repositories;

use App\Models\LedgerEntry;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface LedgerEntryRepositoryInterface
{
    /**
     * Create multiple ledger entries for a transaction.
     *
     * @param int $transactionId
     * @param array $entries Array of ['account_id' => int, 'amount' => int]
     * @return Collection
     */
    public function createForTransaction(int $transactionId, array $entries): Collection;

    /**
     * Get ledger entries for an account.
     *
     * @param int $accountId
     * @param int|null $limit
     * @return Collection
     */
    public function getByAccount(int $accountId, ?int $limit = 50): Collection;

    /**
     * Get recent ledger entries for an account with relations.
     *
     * @param int $accountId
     * @param int $limit
     * @param array $with
     * @return Collection
     */
    public function getRecentByAccount(int $accountId, int $limit = 10, array $with = []): Collection;

    /**
     * Get paginated ledger entries for an account with relations.
     *
     * @param int $accountId
     * @param int $perPage
     * @param array $with
     * @return LengthAwarePaginator
     */
    public function getPaginatedByAccount(int $accountId, int $perPage = 15, array $with = []): LengthAwarePaginator;

    /**
     * Find a ledger entry by transaction ID for a specific account.
     *
     * @param int $accountId
     * @param int $transactionId
     * @return LedgerEntry|null
     */
    public function findByTransactionId(int $accountId, int $transactionId): ?LedgerEntry;
}