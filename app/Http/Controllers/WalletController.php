<?php

namespace App\Http\Controllers;

use App\Http\Requests\Wallet\DepositRequest;
use App\Http\Requests\Wallet\TransferRequest;
use App\Services\TransactionFormatterService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService,
        private TransactionFormatterService $transactionFormatterService
    ) {}

    /**
     * Display the wallet dashboard.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $account = $user->account;

        // Get recent transactions (last 10)
        $recentEntries = $this->walletService->getRecentTransactions($account, 10);
        $recentTransactions = $this->transactionFormatterService->formatTransactions($recentEntries, $account->id);

        return Inertia::render('wallet/dashboard', [
            'account' => $this->walletService->getAccountData($account),
            'recentTransactions' => $recentTransactions,
        ]);
    }

    /**
     * Show the deposit form.
     */
    public function depositForm(Request $request): Response
    {
        $account = $request->user()->account;
        return Inertia::render('wallet/deposit', [
            'account' => $this->walletService->getAccountData($account),
        ]);
    }

    /**
     * Process a deposit.
     */
    public function deposit(DepositRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        
        // Get fresh account data to avoid stale cached relationships
        $userAccount = $this->walletService->getFreshAccount($request->user()->id);
        
        return $this->walletService->processDeposit(
            $userAccount,
            $validated['amount'],
            $validated['description'] ?? null,
            $request
        );
    }

    /**
     * Show the transfer form.
     */
    public function transferForm(Request $request): Response
    {
        $account = $request->user()->account;
        return Inertia::render('wallet/transfer', [
            'account' => $this->walletService->getAccountData($account),
        ]);
    }

    /**
     * Process a transfer.
     */
    public function transfer(TransferRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        
        // Get fresh account data to avoid stale cached relationships
        $userAccount = $this->walletService->getFreshAccount($request->user()->id);
        
        return $this->walletService->processTransfer(
            $userAccount,
            $validated['recipient_account'],
            $validated['amount'],
            $validated['description'] ?? null,
            $request
        );
    }

    /**
     * Show paginated transaction history.
     */
    public function transactions(Request $request): Response
    {
        $user = $request->user();
        $account = $user->account;

        $transactions = $this->walletService->getPaginatedTransactions($account, 15);
        $transactions->through(function ($entry) use ($account) {
            return $this->transactionFormatterService->formatTransaction($entry, $account->id);
        });

        return Inertia::render('wallet/transactions', [
            'account' => $this->walletService->getAccountData($account),
            'transactions' => $transactions,
        ]);
    }

    /**
     * Show a specific transaction.
     */
    public function show(Request $request, int $transactionId): Response
    {
        $user = $request->user();
        $account = $user->account;

        $entry = $this->walletService->getLedgerEntryByTransactionId($account->id, $transactionId);
        
        return Inertia::render('wallet/transaction-detail', [
            'transaction' => $this->transactionFormatterService->formatTransaction($entry, $account->id, true),
        ]);
    }
}