<?php

namespace App\Repositories;

use App\Models\Account;
use Illuminate\Support\Collection;

interface AccountRepositoryInterface
{
    /**
     * Create a new account for a user.
     *
     * @param int $userId
     * @return Account
     */
    public function create(int $userId): Account;

    /**
     * Find an account by its account number.
     *
     * @param string $accountNumber
     * @return Account|null
     */
    public function findByAccountNumber(string $accountNumber): ?Account;

    /**
     * Find an account by user ID.
     *
     * @param int $userId
     * @return Account|null
     */
    public function findByUserId(int $userId): ?Account;

    /**
     * Find an account by user ID or fail.
     *
     * @param int $userId
     * @return Account
     */
    public function findByUserIdOrFail(int $userId): Account;

    /**
     * Get fresh account data to avoid stale cached relationships.
     *
     * @param int $userId
     * @return Account
     */
    public function getFreshAccount(int $userId): Account;

    /**
     * Lock a single account for update within a transaction.
     *
     * @param int $accountId
     * @return Account|null
     */
    public function lockForUpdateSingle(int $accountId): ?Account;

    /**
     * Lock two accounts for update within a transaction.
     *
     * @param int $accountId1
     * @param int $accountId2
     * @return Collection
     */
    public function lockForUpdateMultiple(int $accountId1, int $accountId2): Collection;
}