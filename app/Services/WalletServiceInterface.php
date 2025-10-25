<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InvalidAccountStatusException;
use App\Models\Account;
use App\Models\LedgerEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface WalletServiceInterface
{
    /**
     * Get account by user ID.
     *
     * @param int $userId
     * @return Account
     */
    public function getAccountByUserId(int $userId): Account;

    /**
     * Get fresh account data to avoid stale cached relationships.
     *
     * @param int $userId
     * @return Account
     */
    public function getFreshAccount(int $userId): Account;

    /**
     * Format account data for views.
     *
     * @param Account $account
     * @return array
     */
    public function getAccountData(Account $account): array;

    /**
     * Get recent transactions for an account.
     *
     * @param Account $account
     * @param int $limit
     * @return Collection
     */
    public function getRecentTransactions(Account $account, int $limit = 10): Collection;

    /**
     * Get paginated transactions for an account.
     *
     * @param Account $account
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getPaginatedTransactions(Account $account, int $perPage = 15): LengthAwarePaginator;

    /**
     * Get a ledger entry by transaction ID for a specific account.
     *
     * @param int $accountId
     * @param int $transactionId
     * @return LedgerEntry
     */
    public function getLedgerEntryByTransactionId(int $accountId, int $transactionId): LedgerEntry;

    /**
     * Process a deposit and return appropriate response.
     *
     * @param Account $account
     * @param int $amount
     * @param string|null $description
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    public function processDeposit(
        Account $account,
        int $amount,
        ?string $description,
        Request $request
    ): RedirectResponse|JsonResponse;

    /**
     * Process a transfer and return appropriate response.
     *
     * @param Account $fromAccount
     * @param string $recipientAccountNumber
     * @param int $amount
     * @param string|null $description
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    public function processTransfer(
        Account $fromAccount,
        string $recipientAccountNumber,
        int $amount,
        ?string $description,
        Request $request
    ): RedirectResponse|JsonResponse;
}