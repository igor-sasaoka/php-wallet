<?php

namespace App\Services;

use App\Models\LedgerEntry;
use Illuminate\Support\Collection;

class TransactionFormatterService implements TransactionFormatterServiceInterface
{
    /**
     * Format a ledger entry as a transaction for the frontend.
     *
     * @param LedgerEntry $entry
     * @param int $accountId
     * @param bool $detailed
     * @return array
     */
    public function formatTransaction(LedgerEntry $entry, int $accountId, bool $detailed = false): array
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

    /**
     * Format a collection of ledger entries as transactions.
     *
     * @param Collection $entries
     * @param int $accountId
     * @param bool $detailed
     * @return Collection
     */
    public function formatTransactions(Collection $entries, int $accountId, bool $detailed = false): Collection
    {
        return $entries->map(function ($entry) use ($accountId, $detailed) {
            return $this->formatTransaction($entry, $accountId, $detailed);
        });
    }

    /**
     * Format amount in cents to Brazilian currency format.
     *
     * @param int $amountInCents
     * @return string
     */
    public function formatAmount(int $amountInCents): string
    {
        return 'R$ ' . number_format(abs($amountInCents) / 100, 2, ',', '.');
    }
}