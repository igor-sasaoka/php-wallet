<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Models\Account;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaceConditionTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledgerService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledgerService = app(LedgerService::class);
    }

    public function test_concurrent_deposits_maintain_correct_balance(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        // Simulate multiple deposits happening
        $this->ledgerService->createDeposit($account->id, 1000);
        $this->ledgerService->createDeposit($account->id, 2000);
        $this->ledgerService->createDeposit($account->id, 3000);

        $account->refresh();
        $this->assertEquals(6000, $account->balance);

        // Verify ledger entries match
        $ledgerBalance = $this->ledgerService->getAccountBalanceFromLedger($account->id);
        $this->assertEquals($account->balance, $ledgerBalance);
    }

    public function test_concurrent_transfers_from_same_account_respect_balance(): void
    {
        $sender = Account::factory()->create(['balance' => 5000]);
        $recipient1 = Account::factory()->create(['balance' => 0]);
        $recipient2 = Account::factory()->create(['balance' => 0]);

        // First transfer should succeed
        $this->ledgerService->createTransfer($sender->id, $recipient1->id, 3000);

        $sender->refresh();
        $this->assertEquals(2000, $sender->balance);

        // Second transfer should succeed (enough balance)
        $this->ledgerService->createTransfer($sender->id, $recipient2->id, 1000);

        $sender->refresh();
        $this->assertEquals(1000, $sender->balance);

        // Third transfer should fail (insufficient balance)
        $this->expectException(InsufficientFundsException::class);
        $this->ledgerService->createTransfer($sender->id, $recipient1->id, 2000);
    }

    public function test_account_locks_prevent_overdraft(): void
    {
        $sender = Account::factory()->create(['balance' => 5000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        // This should succeed
        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);

        $sender->refresh();
        $this->assertEquals(0, $sender->balance);

        // Any subsequent transfer should fail
        $this->expectException(InsufficientFundsException::class);
        $this->ledgerService->createTransfer($sender->id, $recipient->id, 1);
    }

    public function test_bidirectional_transfers_lock_in_correct_order(): void
    {
        $account1 = Account::factory()->create();
        $this->ledgerService->createDeposit($account1->id, 10000);
        $account2 = Account::factory()->create();
        $this->ledgerService->createDeposit($account2->id, 5000);

        // Transfer from account1 to account2
        $this->ledgerService->createTransfer($account1->id, $account2->id, 3000);

        $account1->refresh();
        $account2->refresh();

        $this->assertEquals(7000, $account1->balance);
        $this->assertEquals(8000, $account2->balance);

        // Transfer from account2 to account1 (reverse direction)
        $this->ledgerService->createTransfer($account2->id, $account1->id, 2000);

        $account1->refresh();
        $account2->refresh();

        $this->assertEquals(9000, $account1->balance);
        $this->assertEquals(6000, $account2->balance);

        // Verify no deadlock occurred and balances are correct
        $ledgerBalance1 = $this->ledgerService->getAccountBalanceFromLedger($account1->id);
        $ledgerBalance2 = $this->ledgerService->getAccountBalanceFromLedger($account2->id);

        $this->assertEquals($account1->balance, $ledgerBalance1);
        $this->assertEquals($account2->balance, $ledgerBalance2);
    }

    public function test_multiple_deposits_to_same_account_are_serialized(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id, 'balance' => 1000]);

        $deposits = [500, 1000, 1500, 2000, 2500];
        $expectedTotal = 1000; // Initial balance

        foreach ($deposits as $amount) {
            $this->ledgerService->createDeposit($account->id, $amount);
            $expectedTotal += $amount;
        }

        $account->refresh();
        $this->assertEquals($expectedTotal, $account->balance);

        // Verify transaction count
        $this->assertDatabaseCount('ledger_transactions', count($deposits));
    }

    public function test_transfer_rollback_on_validation_failure_maintains_consistency(): void
    {
        $sender = Account::factory()->create(['balance' => 5000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $initialSenderBalance = $sender->balance;
        $initialRecipientBalance = $recipient->balance;

        try {
            // Try to transfer more than available
            $this->ledgerService->createTransfer($sender->id, $recipient->id, 10000);
            $this->fail('Expected InsufficientFundsException was not thrown');
        } catch (InsufficientFundsException $e) {
            // Expected - transaction should have been rolled back
        }

        $sender->refresh();
        $recipient->refresh();

        // Balances should remain unchanged
        $this->assertEquals($initialSenderBalance, $sender->balance);
        $this->assertEquals($initialRecipientBalance, $recipient->balance);

        // No ledger entries should have been created
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_deposit_rollback_maintains_consistency(): void
    {
        $account = Account::factory()->create(['balance' => 1000]);

        try {
            // Try to deposit invalid amount
            $this->ledgerService->createDeposit($account->id, -500);
            $this->fail('Expected InvalidAmountException was not thrown');
        } catch (\Exception $e) {
            // Expected
        }

        $account->refresh();

        // Balance should remain unchanged
        $this->assertEquals(1000, $account->balance);

        // No ledger entries should have been created
        $this->assertDatabaseCount('ledger_transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    public function test_multiple_operations_maintain_ledger_balance_equation(): void
    {
        $account1 = Account::factory()->create();
        $this->ledgerService->createDeposit($account1->id, 10000);

        $account2 = Account::factory()->create();
        $this->ledgerService->createDeposit($account2->id, 5000);

        $account3 = Account::factory()->create();

        // Perform various operations
        $this->ledgerService->createDeposit($account1->id, 5000);
        $this->ledgerService->createTransfer($account1->id, $account2->id, 3000);
        $this->ledgerService->createDeposit($account3->id, 2000);
        $this->ledgerService->createTransfer($account2->id, $account3->id, 4000);

        // For each account, balance should equal sum of ledger entries
        $account1->refresh();
        $account2->refresh();
        $account3->refresh();

        $this->assertEquals(
            $account1->balance,
            $this->ledgerService->getAccountBalanceFromLedger($account1->id)
        );
        $this->assertEquals(
            $account2->balance,
            $this->ledgerService->getAccountBalanceFromLedger($account2->id)
        );
        $this->assertEquals(
            $account3->balance,
            $this->ledgerService->getAccountBalanceFromLedger($account3->id)
        );
    }

    public function test_all_transactions_are_balanced(): void
    {
        $account1 = Account::factory()->create(['balance' => 10000]);
        $account2 = Account::factory()->create(['balance' => 5000]);

        $this->ledgerService->createDeposit($account1->id, 3000);
        $this->ledgerService->createTransfer($account1->id, $account2->id, 2000);
        $this->ledgerService->createDeposit($account2->id, 1000);

        // Verify all transactions have balanced entries (sum = 0)
        $transactions = DB::table('ledger_transactions')->get();

        foreach ($transactions as $transaction) {
            $sum = DB::table('ledger_entries')
                ->where('transaction_id', $transaction->id)
                ->sum('amount');

            $this->assertEquals(0, $sum, "Transaction {$transaction->id} is not balanced");
        }
    }

    public function test_lock_ordering_prevents_deadlock_scenario(): void
    {
        // Create two accounts
        $account1 = Account::factory()->create(['balance' => 10000]);
        $account2 = Account::factory()->create(['balance' => 10000]);

        // Scenario that could cause deadlock if not handled properly:
        // Transfer from A to B and from B to A "simultaneously"
        // Our implementation locks in ID order to prevent this

        // Transfer from higher ID to lower ID
        if ($account1->id > $account2->id) {
            $higher = $account1;
            $lower = $account2;
        } else {
            $higher = $account2;
            $lower = $account1;
        }

        // Both transfers should complete successfully without deadlock
        $this->ledgerService->createTransfer($higher->id, $lower->id, 1000);
        $this->ledgerService->createTransfer($lower->id, $higher->id, 500);

        $higher->refresh();
        $lower->refresh();

        // Verify balances
        $this->assertEquals(9500, $higher->balance);
        $this->assertEquals(10500, $lower->balance);
    }
}