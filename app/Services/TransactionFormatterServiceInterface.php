<?php

namespace App\Services;

use App\Models\LedgerEntry;
use Illuminate\Support\Collection;

interface TransactionFormatterServiceInterface
{
    /**
     * Format a ledger entry as a transaction for the frontend.
     *
     * @param LedgerEntry $entry
     * @param int $accountId
     * @param bool $detailed
     * @return array
     */
    public function formatTransaction(LedgerEntry $entry, int $accountId, bool $detailed = false): array;

    /**
     * Format a collection of ledger entries as transactions.
     *
     * @param Collection $entries
     * @param int $accountId
     * @param bool $detailed
     * @return Collection
     */
    public function formatTransactions(Collection $entries, int $accountId, bool $detailed = false): Collection;

    /**
     * Format amount in cents to Brazilian currency format.
     *
     * @param int $amountInCents
     * @return string
     */
    public function formatAmount(int $amountInCents): string;
}