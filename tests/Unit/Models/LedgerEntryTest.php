<?php

namespace Tests\Unit\Models;

use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_belongs_to_transaction(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'deposit']);
        $account = Account::factory()->create();

        $entry = LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
            'amount' => 1000,
        ]);

        $this->assertInstanceOf(LedgerTransaction::class, $entry->transaction);
        $this->assertEquals($transaction->id, $entry->transaction->id);
    }

    public function test_entry_belongs_to_account(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'deposit']);
        $account = Account::factory()->create();

        $entry = LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
            'amount' => 1000,
        ]);

        $this->assertInstanceOf(Account::class, $entry->account);
        $this->assertEquals($account->id, $entry->account->id);
    }

    public function test_is_debit_returns_true_for_positive_amount(): void
    {
        $entry = LedgerEntry::create([
            'transaction_id' => LedgerTransaction::create(['type' => 'deposit'])->id,
            'account_id' => Account::factory()->create()->id,
            'amount' => 1000,
        ]);

        $this->assertTrue($entry->isDebit());
        $this->assertFalse($entry->isCredit());
    }

    public function test_is_credit_returns_true_for_negative_amount(): void
    {
        $entry = LedgerEntry::create([
            'transaction_id' => LedgerTransaction::create(['type' => 'deposit'])->id,
            'account_id' => Account::factory()->create()->id,
            'amount' => -1000,
        ]);

        $this->assertTrue($entry->isCredit());
        $this->assertFalse($entry->isDebit());
    }

    public function test_absolute_amount_attribute_returns_positive_value(): void
    {
        $entry1 = LedgerEntry::create([
            'transaction_id' => LedgerTransaction::create(['type' => 'deposit'])->id,
            'account_id' => Account::factory()->create()->id,
            'amount' => 5000,
        ]);

        $entry2 = LedgerEntry::create([
            'transaction_id' => LedgerTransaction::create(['type' => 'deposit'])->id,
            'account_id' => Account::factory()->create()->id,
            'amount' => -5000,
        ]);

        $this->assertEquals(5000, $entry1->absolute_amount);
        $this->assertEquals(5000, $entry2->absolute_amount);
    }

    public function test_amount_is_cast_to_integer(): void
    {
        $entry = LedgerEntry::create([
            'transaction_id' => LedgerTransaction::create(['type' => 'deposit'])->id,
            'account_id' => Account::factory()->create()->id,
            'amount' => 1000,
        ]);

        $this->assertIsInt($entry->amount);
    }
}