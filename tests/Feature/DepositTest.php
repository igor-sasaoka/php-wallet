<?php

namespace Tests\Feature;

use App\Exceptions\AccountNotFoundException;
use App\Exceptions\InvalidAccountStatusException;
use App\Exceptions\InvalidAmountException;
use App\Models\Account;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $ledgerService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledgerService = app(LedgerService::class);
    }

    public function test_successful_deposit_creates_transaction_and_entries(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $transaction = $this->ledgerService->createDeposit(
            $account->id,
            10000,
            ['description' => 'Test deposit']
        );

        $this->assertDatabaseHas('ledger_transactions', [
            'id' => $transaction->id,
            'type' => 'deposit',
        ]);

        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertEquals(0, $transaction->entries->sum('amount'));
    }

    public function test_deposit_updates_account_balance(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id, 'balance' => 5000]);

        $this->ledgerService->createDeposit($account->id, 10000);

        $account->refresh();
        $this->assertEquals(15000, $account->balance);
    }

    public function test_deposit_stores_metadata(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $metadata = [
            'description' => 'Salário de outubro',
            'reference' => 'SAL-2025-10',
        ];

        $transaction = $this->ledgerService->createDeposit($account->id, 50000, $metadata);

        $this->assertEquals($metadata, $transaction->metadata);
    }

    public function test_deposit_creates_balanced_entries(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $transaction = $this->ledgerService->createDeposit($account->id, 10000);

        $entries = $transaction->entries;
        $this->assertCount(2, $entries);

        // One entry should be positive (debit to user account)
        $this->assertEquals(10000, $entries->where('account_id', $account->id)->first()->amount);

        // One entry should be negative (credit from system account)
        $systemEntry = $entries->where('account_id', '!=', $account->id)->first();
        $this->assertEquals(-10000, $systemEntry->amount);

        // Sum should be zero
        $this->assertEquals(0, $entries->sum('amount'));
    }

    public function test_deposit_with_zero_amount_throws_exception(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->expectException(InvalidAmountException::class);
        $this->expectExceptionMessage('O valor do depósito deve ser maior que 0');

        $this->ledgerService->createDeposit($account->id, 0);
    }

    public function test_deposit_with_negative_amount_throws_exception(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->expectException(InvalidAmountException::class);
        $this->ledgerService->createDeposit($account->id, -1000);
    }

    public function test_deposit_to_nonexistent_account_throws_exception(): void
    {
        $this->expectException(AccountNotFoundException::class);
        $this->expectExceptionMessage('Conta 99999 não encontrada');

        $this->ledgerService->createDeposit(99999, 10000);
    }

    public function test_deposit_to_suspended_account_throws_exception(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create([
            'user_id' => $user->id,
            'status' => 'suspended',
        ]);

        $this->expectException(InvalidAccountStatusException::class);
        $this->expectExceptionMessage('não está ativa');

        $this->ledgerService->createDeposit($account->id, 10000);
    }

    public function test_deposit_to_closed_account_throws_exception(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create([
            'user_id' => $user->id,
            'status' => 'closed',
        ]);

        $this->expectException(InvalidAccountStatusException::class);

        $this->ledgerService->createDeposit($account->id, 10000);
    }

    public function test_system_account_is_created_on_first_deposit(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->assertDatabaseMissing('accounts', [
            'account_type' => 'system',
        ]);

        $this->ledgerService->createDeposit($account->id, 10000);

        $this->assertDatabaseHas('accounts', [
            'account_type' => 'system',
            'account_number' => 'SYSTEM_000000',
            'user_id' => null,
            'status' => 'active',
        ]);
    }

    public function test_multiple_deposits_accumulate_balance(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id, 'balance' => 0]);

        $this->ledgerService->createDeposit($account->id, 10000);
        $this->ledgerService->createDeposit($account->id, 5000);
        $this->ledgerService->createDeposit($account->id, 3000);

        $account->refresh();
        $this->assertEquals(18000, $account->balance);
    }

    public function test_deposit_balance_matches_ledger_entries(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id, 'balance' => 0]);

        $this->ledgerService->createDeposit($account->id, 10000);
        $this->ledgerService->createDeposit($account->id, 5000);

        $account->refresh();
        $ledgerBalance = $this->ledgerService->getAccountBalanceFromLedger($account->id);

        $this->assertEquals($account->balance, $ledgerBalance);
    }
}