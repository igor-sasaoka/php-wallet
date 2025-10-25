<?php

namespace Tests\Feature;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InsufficientFundsException;
use App\Exceptions\InvalidAccountStatusException;
use App\Exceptions\InvalidAmountException;
use App\Models\Account;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledgerService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledgerService = app(LedgerService::class);
    }

    public function test_successful_transfer_creates_transaction_and_entries(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $transaction = $this->ledgerService->createTransfer(
            $sender->id,
            $recipient->id,
            5000
        );

        $this->assertDatabaseHas('ledger_transactions', [
            'id' => $transaction->id,
            'type' => 'transfer',
        ]);

        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertEquals(0, $transaction->entries->sum('amount'));
    }

    public function test_transfer_updates_both_account_balances(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 2000]);

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);

        $sender->refresh();
        $recipient->refresh();

        $this->assertEquals(5000, $sender->balance);
        $this->assertEquals(7000, $recipient->balance);
    }

    public function test_transfer_stores_metadata(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $metadata = [
            'description' => 'Pagamento de serviços',
            'reference' => 'PAG-2025-001',
        ];

        $transaction = $this->ledgerService->createTransfer(
            $sender->id,
            $recipient->id,
            5000,
            $metadata
        );

        $this->assertEquals($metadata, $transaction->metadata);
    }

    public function test_transfer_creates_balanced_entries(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $transaction = $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);

        $entries = $transaction->entries;
        $this->assertCount(2, $entries);

        // Sender entry should be negative (credit)
        $this->assertEquals(-5000, $entries->where('account_id', $sender->id)->first()->amount);

        // Recipient entry should be positive (debit)
        $this->assertEquals(5000, $entries->where('account_id', $recipient->id)->first()->amount);

        // Sum should be zero
        $this->assertEquals(0, $entries->sum('amount'));
    }

    public function test_transfer_with_insufficient_balance_throws_exception(): void
    {
        $sender = Account::factory()->create(['balance' => 1000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->expectException(InsufficientFundsException::class);
        $this->expectExceptionMessage('Saldo insuficiente');

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);
    }

    public function test_transfer_with_exact_balance_succeeds(): void
    {
        $sender = Account::factory()->create(['balance' => 5000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);

        $sender->refresh();
        $this->assertEquals(0, $sender->balance);
    }

    public function test_transfer_with_zero_amount_throws_exception(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('O valor da transferência deve ser maior que 0');

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 0);
    }

    public function test_transfer_with_negative_amount_throws_exception(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->expectException(InvalidAmountException::class);

        $this->ledgerService->createTransfer($sender->id, $recipient->id, -1000);
    }

    public function test_transfer_to_same_account_throws_exception(): void
    {
        $account = Account::factory()->create(['balance' => 10000]);

        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('Não é possível transferir para a mesma conta');

        $this->ledgerService->createTransfer($account->id, $account->id, 5000);
    }

    public function test_transfer_from_nonexistent_account_throws_exception(): void
    {
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->expectException(AccountNotFoundException::class);
        $this->expectExceptionMessage('Conta de origem');

        $this->ledgerService->createTransfer(99999, $recipient->id, 5000);
    }

    public function test_transfer_to_nonexistent_account_throws_exception(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);

        $this->expectException(AccountNotFoundException::class);
        $this->expectExceptionMessage('Conta de destino');

        $this->ledgerService->createTransfer($sender->id, 99999, 5000);
    }

    public function test_transfer_from_suspended_account_throws_exception(): void
    {
        $sender = Account::factory()->create([
            'balance' => 10000,
            'status' => 'suspended',
        ]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $this->expectException(InvalidAccountStatusException::class);
        $this->expectExceptionMessage('Conta de origem');

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);
    }

    public function test_transfer_to_suspended_account_throws_exception(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create([
            'balance' => 0,
            'status' => 'suspended',
        ]);

        $this->expectException(InvalidAccountStatusException::class);
        $this->expectExceptionMessage('Conta de destino');

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);
    }

    public function test_multiple_transfers_update_balances_correctly(): void
    {
        $account1 = Account::factory()->create(['balance' => 10000]);
        $account2 = Account::factory()->create(['balance' => 5000]);
        $account3 = Account::factory()->create(['balance' => 0]);

        // Account 1 -> Account 2: 2000
        $this->ledgerService->createTransfer($account1->id, $account2->id, 2000);

        // Account 2 -> Account 3: 3000
        $this->ledgerService->createTransfer($account2->id, $account3->id, 3000);

        // Account 1 -> Account 3: 1000
        $this->ledgerService->createTransfer($account1->id, $account3->id, 1000);

        $account1->refresh();
        $account2->refresh();
        $account3->refresh();

        $this->assertEquals(7000, $account1->balance);  // 10000 - 2000 - 1000
        $this->assertEquals(4000, $account2->balance);  // 5000 + 2000 - 3000
        $this->assertEquals(4000, $account3->balance);  // 0 + 3000 + 1000
    }

    public function test_transfer_balances_match_ledger_entries(): void
    {
        $sender = Account::factory()->create(['balance' => 10000]);
        $recipient = Account::factory()->create(['balance' => 5000]);

        $this->ledgerService->createTransfer($sender->id, $recipient->id, 3000);

        $sender->refresh();
        $recipient->refresh();

        $senderLedgerBalance = 10000 - 3000;
        $recipientLedgerBalance = 5000 + 3000;
 
        $this->assertEquals($sender->balance, $senderLedgerBalance);
        $this->assertEquals($recipient->balance, $recipientLedgerBalance);
    }

    public function test_failed_transfer_does_not_update_balances(): void
    {
        $sender = Account::factory()->create(['balance' => 1000]);
        $recipient = Account::factory()->create(['balance' => 0]);

        $initialSenderBalance = $sender->balance;
        $initialRecipientBalance = $recipient->balance;

        try {
            $this->ledgerService->createTransfer($sender->id, $recipient->id, 5000);
        } catch (InsufficientFundsException $e) {
            // Expected exception
        }

        $sender->refresh();
        $recipient->refresh();

        $this->assertEquals($initialSenderBalance, $sender->balance);
        $this->assertEquals($initialRecipientBalance, $recipient->balance);
    }

    public function test_transfer_total_money_in_system_remains_constant(): void
    {
        $account1 = Account::factory()->create(['balance' => 10000]);
        $account2 = Account::factory()->create(['balance' => 5000]);
        $account3 = Account::factory()->create(['balance' => 3000]);

        $totalBefore = $account1->balance + $account2->balance + $account3->balance;

        $this->ledgerService->createTransfer($account1->id, $account2->id, 2000);
        $this->ledgerService->createTransfer($account2->id, $account3->id, 1000);

        $account1->refresh();
        $account2->refresh();
        $account3->refresh();

        $totalAfter = $account1->balance + $account2->balance + $account3->balance;

        $this->assertEquals($totalBefore, $totalAfter);
    }
}