<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InvalidAccountStatusException;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Repositories\AccountRepository;
use App\Repositories\LedgerEntryRepository;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WalletService implements WalletServiceInterface
{
    public function __construct(
        private LedgerService $ledgerService,
        private AccountRepository $accountRepository,
        private LedgerEntryRepository $ledgerEntryRepository
    ) {}

    /**
     * Get account by user ID.
     *
     * @param int $userId
     * @return Account
     */
    public function getAccountByUserId(int $userId): Account
    {
        return $this->accountRepository->findByUserIdOrFail($userId);
    }

    /**
     * Get fresh account data to avoid stale cached relationships.
     *
     * @param int $userId
     * @return Account
     */
    public function getFreshAccount(int $userId): Account
    {
        return $this->accountRepository->getFreshAccount($userId);
    }

    /**
     * Format account data for views.
     *
     * @param Account $account
     * @return array
     */
    public function getAccountData(Account $account): array
    {
        return [
            'id' => $account->id,
            'account_number' => $account->account_number,
            'balance' => $account->balance,
            'formatted_balance' => $account->formatted_balance,
            'status' => $account->status,
        ];
    }

    /**
     * Get recent transactions for an account.
     *
     * @param Account $account
     * @param int $limit
     * @return Collection
     */
    public function getRecentTransactions(Account $account, int $limit = 10): Collection
    {
        return $this->ledgerEntryRepository->getRecentByAccount($account->id, $limit, [
            'transaction', 
            'transaction.entries.account.user'
        ]);
    }

    /**
     * Get paginated transactions for an account.
     *
     * @param Account $account
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getPaginatedTransactions(Account $account, int $perPage = 15): LengthAwarePaginator
    {
        return $this->ledgerEntryRepository->getPaginatedByAccount($account->id, $perPage, [
            'transaction',
            'transaction.entries.account.user'
        ]);
    }

    /**
     * Get a ledger entry by transaction ID for a specific account.
     *
     * @param int $accountId
     * @param int $transactionId
     * @return LedgerEntry
     */
    public function getLedgerEntryByTransactionId(int $accountId, int $transactionId): LedgerEntry
    {
        $entry = $this->ledgerEntryRepository->findByTransactionId($accountId, $transactionId);
        
        if (!$entry) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException();
        }
        
        return $entry;
    }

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
    ): RedirectResponse|JsonResponse {
        try {
            $this->ledgerService->createDeposit(
                $account->id,
                $amount,
                [
                    'description' => $description,
                ]
            );

            return redirect()
                ->route('wallet.dashboard')
                ->with('success', 'Depósito realizado com sucesso!');
                
        } catch (InvalidAmountException $e) {
            return $this->handleAmountException($e, $request);
            
        } catch (AccountNotFoundException | InvalidAccountStatusException $e) {
            return $this->handleGeneralException($e, $request);
        }
    }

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
    ): RedirectResponse|JsonResponse {
        // Find recipient account
        $recipientAccount = $this->accountRepository->findByAccountNumber($recipientAccountNumber);
        
        if (!$recipientAccount) {
            $error = 'Conta de destino não encontrada';
            return $this->handleAccountNotFoundException($error, $request);
        }
        
        // Check insufficient funds BEFORE starting transaction (for proper idempotency caching)
        if ($fromAccount->balance < $amount) {
            $error = 'Saldo insuficiente para esta transferência';
            return $this->handleInsufficientFundsException($error, $request);
        }
        
        try {
            $this->ledgerService->createTransfer(
                $fromAccount->id,
                $recipientAccount->id,
                $amount,
                [
                    'description' => $description,
                    'recipient_account' => $recipientAccount->account_number,
                ]
            );

            return redirect()
                ->route('wallet.dashboard')
                ->with('success', 'Transferência realizada com sucesso!');
                
        } catch (InsufficientFundsException $e) {
            // This should not happen due to pre-check, but handle just in case
            $error = 'Saldo insuficiente para esta transferência';
            return $this->handleInsufficientFundsException($error, $request);
            
        } catch (InvalidAmountException $e) {
            return $this->handleAmountException($e, $request);
            
        } catch (AccountNotFoundException | InvalidAccountStatusException $e) {
            return $this->handleGeneralException($e, $request);
        }
    }

    /**
     * Handle amount exception responses.
     *
     * @param InvalidAmountException $e
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    private function handleAmountException(InvalidAmountException $e, Request $request): RedirectResponse|JsonResponse
    {
        if ($request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => $e->getMessage(),
                'errors' => ['amount' => [$e->getMessage()]],
            ], 422);
        }
        return back()->withErrors(['amount' => $e->getMessage()])->withInput();
    }

    /**
     * Handle insufficient funds exception responses.
     *
     * @param string $error
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    private function handleInsufficientFundsException(string $error, Request $request): RedirectResponse|JsonResponse
    {
        if ($request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => $error,
                'errors' => ['amount' => [$error]],
            ], 422);
        }
        return back()->withErrors(['amount' => $error])->withInput();
    }

    /**
     * Handle account not found exception responses.
     *
     * @param string $error
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    private function handleAccountNotFoundException(string $error, Request $request): RedirectResponse|JsonResponse
    {
        if ($request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => $error,
            ], 422);
        }
        return back()->withErrors(['error' => $error])->withInput();
    }

    /**
     * Handle general exception responses.
     *
     * @param \Exception $e
     * @param Request $request
     * @return RedirectResponse|JsonResponse
     */
    private function handleGeneralException(\Exception $e, Request $request): RedirectResponse|JsonResponse
    {
        if ($request->hasHeader('Idempotency-Key')) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
        return back()->withErrors(['error' => $e->getMessage()])->withInput();
    }
}