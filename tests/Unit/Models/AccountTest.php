<?php

namespace Tests\Unit\Models;

use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $account->user);
        $this->assertEquals($user->id, $account->user->id);
    }

    public function test_account_has_ledger_entries_relationship(): void
    {
        $account = Account::factory()->create();
        $transaction = LedgerTransaction::create(['type' => 'deposit']);

        LedgerEntry::create([
            'transaction_id' => $transaction->id,
            'account_id' => $account->id,
            'amount' => 1000,
        ]);

        $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $account->ledgerEntries);
        $this->assertCount(1, $account->ledgerEntries);
    }

    public function test_account_number_is_generated_on_creation(): void
    {
        $account = Account::factory()->create();

        $this->assertNotNull($account->account_number);
        $this->assertStringStartsWith('USER_', $account->account_number);
        $this->assertEquals(11, strlen($account->account_number)); // USER_ + 6 digits
    }

    public function test_system_account_gets_correct_account_number(): void
    {
        $account = Account::create([
            'user_id' => null,
            'account_type' => 'system',
            'status' => 'active',
        ]);

        $this->assertEquals('SYSTEM_000000', $account->account_number);
    }

    public function test_account_numbers_are_unique(): void
    {
        $account1 = Account::factory()->create();
        $account2 = Account::factory()->create();

        $this->assertNotEquals($account1->account_number, $account2->account_number);
    }

    public function test_balance_in_reais_attribute(): void
    {
        $account = Account::factory()->create(['balance' => 12345]);

        $this->assertEquals(123.45, $account->balance_in_reais);
    }

    public function test_formatted_balance_attribute(): void
    {
        $account = Account::factory()->create(['balance' => 123456]);

        $this->assertEquals('R$ 1.234,56', $account->formatted_balance);
    }

    public function test_is_active_returns_true_for_active_account(): void
    {
        $account = Account::factory()->create(['status' => 'active']);

        $this->assertTrue($account->isActive());
    }

    public function test_is_active_returns_false_for_suspended_account(): void
    {
        $account = Account::factory()->create(['status' => 'suspended']);

        $this->assertFalse($account->isActive());
    }

    public function test_is_active_returns_false_for_closed_account(): void
    {
        $account = Account::factory()->create(['status' => 'closed']);

        $this->assertFalse($account->isActive());
    }

    public function test_is_system_account_returns_true_for_system_type(): void
    {
        $account = Account::create([
            'user_id' => null,
            'account_type' => 'system',
            'status' => 'active',
        ]);

        $this->assertTrue($account->isSystemAccount());
    }

    public function test_is_system_account_returns_false_for_user_type(): void
    {
        $account = Account::factory()->create(['account_type' => 'user']);

        $this->assertFalse($account->isSystemAccount());
    }

    public function test_balance_is_cast_to_integer(): void
    {
        $account = Account::factory()->create(['balance' => 1000]);

        $this->assertIsInt($account->balance);
    }

    public function test_balance_and_account_number_are_guarded(): void
    {
        $account = Account::factory()->make();

        // These should be in the guarded array
        $this->assertContains('balance', $account->getGuarded());
        $this->assertContains('account_number', $account->getGuarded());
    }

    public function test_user_id_account_type_and_status_are_fillable(): void
    {
        $fillable = (new Account())->getFillable();

        $this->assertContains('user_id', $fillable);
        $this->assertContains('account_type', $fillable);
        $this->assertContains('status', $fillable);
    }
}