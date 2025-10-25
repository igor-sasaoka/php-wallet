<?php

namespace App\Repositories;

use App\Models\Account;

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
        $account = new Account();
        $account->user_id = $userId;
        $account->save();

        return $account;
    }
}