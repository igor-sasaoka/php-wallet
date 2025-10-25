<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\AccountRepositoryInterface;
use App\Repositories\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;

class UserService implements UserServiceInterface
{
    /**
     * Create a new UserService instance.
     *
     * @param UserRepositoryInterface $userRepository
     * @param AccountRepositoryInterface $accountRepository
     */
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private AccountRepositoryInterface $accountRepository
    ) {}

    /**
     * Create a new user with an associated account (balance = R$ 0,00).
     *
     * @param array $userData
     * @return User
     * @throws \Throwable
     */
    public function createUserWithAccount(array $userData): User
    {
        return DB::transaction(function () use ($userData) {
            // 1. Create user
            $user = $this->userRepository->create($userData);

            // 2. Create associated account with default balance of 0 centavos
            $this->accountRepository->create($user->id);

            // 3. Load relationship and return
            return $user->load('account');
        });
    }
}