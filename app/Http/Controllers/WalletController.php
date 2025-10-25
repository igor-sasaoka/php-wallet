<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAmountException;
use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InvalidAccountStatusException;
use App\Http\Requests\Wallet\DepositRequest;
use App\Http\Requests\Wallet\TransferRequest;
use App\Models\Account;
use App\Services\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private LedgerService $ledgerService
    ) {}

    /**
     * Display the wallet dashboard.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $account = $user->account;

        // Get recent transactions (last 10)
        $recentTransactions = $account->ledgerEntries()
            ->with(['transaction', 'transaction.entries.account.user'])
            ->latest()
            ->take(10)
            ->get()
            ->map(function ($entry) use ($account) {
                return $this->formatTransaction($entry, $account->id);
            });

        return Inertia::render('wallet/dashboard', [
            'account' => [
                'id' => $account->id,
                'account_number' => $account->account_number,
                'balance' => $account->balance,
                'formatted_balance' => $account->formatted_balance,
                'status' => $account->status,
            ],
            'recentTransactions' => $recentTransactions,
        ]);
    }

    /**
     * Show the deposit form.
     */
    public function depositForm(Request $request): Response
    {
        return Inertia::render('wallet/deposit', [
            'account' => [
                'id' => $request->user()->account->id,
                'account_number' => $request->user()->account->account_number,
                'balance' => $request->user()->account->balance,
                'formatted_balance' => $request->user()->account->formatted_balance,
            ],
        ]);
    }

    /**
     * Process a deposit.
     */
    public function deposit(DepositRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        
        // Get fresh account data to avoid stale cached relationships
        $userAccount = Account::where('user_id', $request->user()->id)->first();
        
        try {
            $this->ledgerService->createDeposit(
                $userAccount->id,
                $validated['amount'],
                [
                    'description' => $validated['description'] ?? null,
                ]
            );

            return redirect()
                ->route('wallet.dashboard')
                ->with('success', 'Depósito realizado com sucesso!');
                
        } catch (InvalidAmountException $e) {
            // Return JSON for idempotency middleware to cache properly
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['amount' => [$e->getMessage()]],
                ], 422);
            }
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
            
        } catch (AccountNotFoundException | InvalidAccountStatusException $e) {
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }
    }

    /**
     * Show the transfer form.
     */
    public function transferForm(Request $request): Response
    {
        return Inertia::render('wallet/transfer', [
            'account' => [
                'id' => $request->user()->account->id,
                'account_number' => $request->user()->account->account_number,
                'balance' => $request->user()->account->balance,
                'formatted_balance' => $request->user()->account->formatted_balance,
            ],
        ]);
    }

    /**
     * Process a transfer.
     */
    public function transfer(TransferRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        
        // Find recipient account
        $recipientAccount = Account::where('account_number', $validated['recipient_account'])->firstOrFail();
        
        // Check insufficient funds BEFORE starting transaction (for proper idempotency caching)
        // Get fresh account data to avoid stale cached relationships
        $userAccount = Account::where('user_id', $request->user()->id)->first();
        
        if (!$userAccount || $userAccount->balance < $validated['amount']) {
            $error = 'Saldo insuficiente para esta transferência';
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $error,
                    'errors' => ['amount' => [$error]],
                ], 422);
            }
            return back()->withErrors(['amount' => $error])->withInput();
        }
        
        try {
            $this->ledgerService->createTransfer(
                $userAccount->id, // Use the fresh account instance
                $recipientAccount->id,
                $validated['amount'],
                [
                    'description' => $validated['description'] ?? null,
                    'recipient_account' => $recipientAccount->account_number,
                ]
            );

            return redirect()
                ->route('wallet.dashboard')
                ->with('success', 'Transferência realizada com sucesso!');
                
        } catch (InsufficientFundsException $e) {
            // This should not happen due to pre-check, but handle just in case
            $error = 'Saldo insuficiente para esta transferência';
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $error,
                    'errors' => ['amount' => [$error]],
                ], 422);
            }
            return back()->withErrors(['amount' => $error])->withInput();
            
        } catch (InvalidAmountException $e) {
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => ['amount' => [$e->getMessage()]],
                ], 422);
            }
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
            
        } catch (AccountNotFoundException | InvalidAccountStatusException $e) {
            if ($request->hasHeader('Idempotency-Key')) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->withErrors(['error' => $e->getMessage()])->withInput();
        }
    }

    /**
     * Show paginated transaction history.
     */
    public function transactions(Request $request): Response
    {
        $user = $request->user();
        $account = $user->account;

        $transactions = $account->ledgerEntries()
            ->with(['transaction', 'transaction.entries.account.user'])
            ->latest()
            ->paginate(15)
            ->through(function ($entry) use ($account) {
                return $this->formatTransaction($entry, $account->id);
            });

        return Inertia::render('wallet/transactions', [
            'account' => [
                'id' => $account->id,
                'account_number' => $account->account_number,
                'balance' => $account->balance,
                'formatted_balance' => $account->formatted_balance,
            ],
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

        $entry = $account->ledgerEntries()
            ->with(['transaction', 'transaction.entries.account.user'])
            ->whereHas('transaction', function ($query) use ($transactionId) {
                $query->where('id', $transactionId);
            })
            ->firstOrFail();

        return Inertia::render('wallet/transaction-detail', [
            'transaction' => $this->formatTransaction($entry, $account->id, true),
        ]);
    }

    /**
     * Format a ledger entry as a transaction for the frontend.
     */
    private function formatTransaction($entry, int $accountId, bool $detailed = false): array
    {
        $transaction = $entry->transaction;
        $isDebit = $entry->amount > 0;
        
        // Find the counterparty (the other account in the transaction)
        $counterparty = $transaction->entries
            ->where('account_id', '!=', $accountId)
            ->first();

        $formatted = [
            'id' => $transaction->id,
            'type' => $transaction->type,
            'amount' => $entry->amount,
            'formatted_amount' => 'R$ ' . number_format(abs($entry->amount) / 100, 2, ',', '.'),
            'is_debit' => $isDebit,
            'date' => $entry->created_at->format('d/m/Y H:i'),
            'timestamp' => $entry->created_at->toISOString(),
            'description' => $transaction->metadata['description'] ?? null,
        ];

        // Add counterparty information if available
        if ($counterparty && $counterparty->account) {
            $formatted['counterparty'] = [
                'account_number' => $counterparty->account->account_number,
                'name' => $counterparty->account->user?->name ?? 
                         ($counterparty->account->isSystemAccount() ? 'System' : null),
            ];
        }

        // Add detailed information if requested
        if ($detailed) {
            $formatted['metadata'] = $transaction->metadata;
            $formatted['entries'] = $transaction->entries->map(function ($e) {
                return [
                    'account_id' => $e->account_id,
                    'account_number' => $e->account->account_number,
                    'amount' => $e->amount,
                    'formatted_amount' => 'R$ ' . number_format($e->amount / 100, 2, ',', '.'),
                ];
            });
        }

        return $formatted;
    }
}