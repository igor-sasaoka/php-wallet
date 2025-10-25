<?php

namespace App\Repositories;

use App\Models\Account;

interface AccountRepositoryInterface
{
    /**
     * Create a new account for a user.
     *
     * @param int $userId
     * @return Account
     */
    public function create(int $userId): Account;
}