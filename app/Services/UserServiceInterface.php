<?php

namespace App\Services;

use App\Models\User;

interface UserServiceInterface
{
    /**
     * Create a new user with an associated account (balance = R$ 0,00).
     *
     * @param array $userData
     * @return User
     * @throws \Throwable
     */
    public function createUserWithAccount(array $userData): User;
}