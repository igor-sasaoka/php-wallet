<?php

namespace App\Services;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAccountStatusException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\LedgerImbalanceException;
use App\Models\LedgerTransaction;

interface LedgerServiceInterface
{
    /**
     * Create a deposit transaction.
     *
     * @param int $accountId
     * @param int $amountInCentavos
     * @param array|null $metadata
     * @return LedgerTransaction
     * @throws InvalidAmountException
     * @throws AccountNotFoundException
     * @throws InvalidAccountStatusException
     * @throws LedgerImbalanceException
     */
    public function createDeposit(
        int $accountId,
        int $amountInCentavos,
        ?array $metadata = null
    ): LedgerTransaction;

    /**
     * Create a transfer transaction.
     *
     * @param int $fromAccountId
     * @param int $toAccountId
     * @param int $amountInCentavos
     * @param array|null $metadata
     * @return LedgerTransaction
     * @throws InvalidAmountException
     * @throws AccountNotFoundException
     * @throws InvalidAccountStatusException
     * @throws InsufficientFundsException
     * @throws LedgerImbalanceException
     */
    public function createTransfer(
        int $fromAccountId,
        int $toAccountId,
        int $amountInCentavos,
        ?array $metadata = null
    ): LedgerTransaction;

    /**
     * Get account balance from ledger entries (for reconciliation).
     *
     * @param int $accountId
     * @return int
     */
    public function getAccountBalanceFromLedger(int $accountId): int;
}