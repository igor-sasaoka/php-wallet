<?php

namespace Tests\Unit\Models;

use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LedgerTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_transaction_has_entries_relationship(): void
    {
        $transaction = LedgerTransaction::create([
            'type' => 'deposit',
            'metadata' => ['test' => 'data'],
        ]);

        $account = Account::factory()->create();

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
            'amount' => 1000,
        ]);

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $transaction->entries);
        $this->assertCount(1, $transaction->entries);
    }

    public function test_is_balanced_returns_true_when_sum_is_zero(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'deposit']);
        $account1 = Account::factory()->create();
        $account2 = Account::factory()->create();

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account1->id,
            'amount' => 1000,
        ]);

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account2->id,
            'amount' => -1000,
        ]);

        $this->assertTrue($transaction->fresh()->isBalanced());
    }

    public function test_is_balanced_returns_false_when_sum_is_not_zero(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'deposit']);
        $account1 = Account::factory()->create();
        $account2 = Account::factory()->create();

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account1->id,
            'amount' => 1000,
        ]);

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account2->id,
            'amount' => -500,
        ]);

        $this->assertFalse($transaction->fresh()->isBalanced());
    }

    public function test_amount_attribute_returns_absolute_value(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'transfer']);
        $account1 = Account::factory()->create();
        $account2 = Account::factory()->create();

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account1->id,
            'amount' => -5000,
        ]);

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account2->id,
            'amount' => 5000,
        ]);

        $this->assertEquals(5000, $transaction->fresh()->amount);
    }

    public function test_metadata_is_cast_to_array(): void
    {
        $metadata = ['description' => 'Test', 'reference' => 'REF-001'];

        $transaction = LedgerTransaction::create([
            'type' => 'deposit',
            'metadata' => $metadata,
        ]);

        $this->assertIsArray($transaction->metadata);
        $this->assertEquals($metadata, $transaction->metadata);
    }

    public function test_metadata_can_be_null(): void
    {
        $transaction = LedgerTransaction::create([
            'type' => 'deposit',
            'metadata' => null,
        ]);

        $this->assertNull($transaction->metadata);
    }

    public function test_created_at_is_datetime(): void
    {
        $transaction = LedgerTransaction::create(['type' => 'deposit']);

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $transaction->created_at);
    }
}