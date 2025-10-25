<?php

namespace App\Services;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAccountStatusException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\LedgerImbalanceException;
use App\Models\LedgerTransaction;
use App\Repositories\AccountRepository;
use App\Repositories\LedgerEntryRepository;
use App\Repositories\LedgerTransactionRepository;
use Illuminate\Support\Facades\DB;

class LedgerService implements LedgerServiceInterface
{
    public function __construct(
        private LedgerTransactionRepository $transactionRepo,
        private LedgerEntryRepository $entryRepo,
        private AccountRepository $accountRepo
    ) {}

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
    ): LedgerTransaction {
        // Validate amount
        if ($amountInCentavos <= 0) {
            throw new InvalidAmountException('O valor do depósito deve ser maior que 0');
        }

        return DB::transaction(function () use ($accountId, $amountInCentavos, $metadata) {
            // Lock the user account
            $account = $this->accountRepo->lockForUpdateSingle($accountId);

            if (!$account) {
                throw new AccountNotFoundException("Conta {$accountId} não encontrada");
            }

            if (!$account->isActive()) {
                throw new InvalidAccountStatusException(
                    "Conta {$accountId} não está ativa (status: {$account->status})"
                );
            }

            // Get or create system account
            $systemAccount = $this->accountRepo->getOrCreateSystemAccount();

            // Create transaction record
            $transaction = $this->transactionRepo->create('deposit', $metadata);

            // Create ledger entries
            $entries = $this->entryRepo->createForTransaction($transaction->id, [
                ['account_id' => $accountId, 'amount' => $amountInCentavos],
                ['account_id' => $systemAccount->id, 'amount' => -$amountInCentavos],
            ]);

            // Validate transaction balance
            $this->validateTransactionBalance($transaction, $entries);

            // Update account balance
            $account->increment('balance', $amountInCentavos);

            return $transaction->load('entries.account');
        });
    }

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
    ): LedgerTransaction {
        // Validate amount
        if ($amountInCentavos <= 0) {
            throw new InvalidAmountException('O valor da transferência deve ser maior que 0');
        }

        // Validate different accounts
        if ($fromAccountId === $toAccountId) {
            throw new InvalidAmountException('Não é possível transferir para a mesma conta');
        }

        return DB::transaction(function () use ($fromAccountId, $toAccountId, $amountInCentavos, $metadata) {
            // Lock both accounts in sorted order to prevent deadlocks
            $accounts = $this->accountRepo->lockForUpdateMultiple($fromAccountId, $toAccountId)
                ->keyBy('id');

            $fromAccount = $accounts->get($fromAccountId);
            $toAccount = $accounts->get($toAccountId);

            // Validate accounts exist
            if (!$fromAccount) {
                throw new AccountNotFoundException("Conta de origem {$fromAccountId} não encontrada");
            }
            if (!$toAccount) {
                throw new AccountNotFoundException("Conta de destino {$toAccountId} não encontrada");
            }

            // Validate account statuses
            if (!$fromAccount->isActive()) {
                throw new InvalidAccountStatusException(
                    "Conta de origem {$fromAccountId} não está ativa (status: {$fromAccount->status})"
                );
            }
            if (!$toAccount->isActive()) {
                throw new InvalidAccountStatusException(
                    "Conta de destino {$toAccountId} não está ativa (status: {$toAccount->status})"
                );
            }

            // Validate sufficient balance
            if ($fromAccount->balance < $amountInCentavos) {
                throw new InsufficientFundsException(
                    $amountInCentavos,
                    $fromAccount->balance
                );
            }

            // Create transaction record
            $transaction = $this->transactionRepo->create('transfer', $metadata);

            // Create ledger entries (sender gets credit/negative, recipient gets debit/positive)
            $entries = $this->entryRepo->createForTransaction($transaction->id, [
                ['account_id' => $fromAccountId, 'amount' => -$amountInCentavos],
                ['account_id' => $toAccountId, 'amount' => $amountInCentavos],
            ]);

            // Validate transaction balance
            $this->validateTransactionBalance($transaction, $entries);

            // Update account balances
            $fromAccount->decrement('balance', $amountInCentavos);
            $toAccount->increment('balance', $amountInCentavos);

            return $transaction->load('entries.account');
        });
    }

    /**
     * Validate that a transaction is properly balanced.
     *
     * @param LedgerTransaction $transaction
     * @param mixed $entries
     * @return void
     * @throws LedgerImbalanceException
     */
    private function validateTransactionBalance(LedgerTransaction $transaction, $entries): void
    {
        $sum = $entries->sum('amount');

        if ($sum !== 0) {
            throw new LedgerImbalanceException(
                "Transação {$transaction->id} não está balanceada. " .
                "Soma dos lançamentos: {$sum}, Esperado: 0. " 
            );
        }

        if ($entries->count() !== 2) {
            throw new LedgerImbalanceException(
                "Transação {$transaction->id} deve ter exatamente 2 lançamentos. " .
                "Encontrados: {$entries->count()}. " 
            );
        }
    }

    /**
     * Get account balance from ledger entries (for reconciliation).
     *
     * @param int $accountId
     * @return int
     */
    public function getAccountBalanceFromLedger(int $accountId): int
    {
        return $this->entryRepo->getByAccount($accountId, null)->sum('amount');
    }
}