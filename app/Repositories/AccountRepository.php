<?php

namespace App\Repositories;

use App\Models\Account;
use Illuminate\Support\Collection;

class AccountRepository implements AccountRepositoryInterface
{
    /**
     * Create a new account for a user with default balance of 0.
     *
     * @param int $userId
     * @return Account
     */
    public function create(int $userId): Account
    {
        return Account::create([
            'user_id' => $userId,
            'account_type' => 'user',
            'status' => 'active',
        ]);
    }

    /**
     * Find an account by its account number.
     *
     * @param string $accountNumber
     * @return Account|null
     */
    public function findByAccountNumber(string $accountNumber): ?Account
    {
        return Account::where('account_number', $accountNumber)->first();
    }

    /**
     * Create or get the system account.
     *
     * @return Account
     */
    public function getOrCreateSystemAccount(): Account
    {
        return Account::firstOrCreate(
            [
                'account_number' => 'SYSTEM_000000',
                'account_type' => 'system',
            ],
            [
                'user_id' => null,
                'status' => 'active',
                'balance' => 0,
            ]
        );
    }


    /**
     * Lock a single account for update within a transaction.
     *
     * @param int $accountId
     * @return Account|null
     */
    public function lockForUpdateSingle(int $accountId): ?Account
    {
        return Account::where('id', $accountId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Lock two accounts for update within a transaction.
     *
     * @param int $accountId1
     * @param int $accountId2
     * @return Collection
     */
    public function lockForUpdateMultiple(int $accountId1, int $accountId2): Collection
    {
        // Sort IDs to prevent deadlocks
        $ids = [$accountId1, $accountId2];
        sort($ids);

        return Account::whereIn('id', $ids)
            ->lockForUpdate()
            ->get();
    }

    /**
     * Lock account(s) for update within a transaction.
     * Pass single ID or array of IDs.
     *
     * @param int|array $accountIds
     * @return Account|Collection
     */
    public function lockForUpdate(int|array $accountIds): Account|Collection
    {
        $ids = is_array($accountIds) ? $accountIds : [$accountIds];

        // Sort IDs to prevent deadlocks
        sort($ids);

        $accounts = Account::whereIn('id', $ids)
            ->lockForUpdate()
            ->get();

        return is_array($accountIds) ? $accounts : $accounts->first();
    }
}