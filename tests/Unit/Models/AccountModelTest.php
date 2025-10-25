<?php

namespace Tests\Unit\Models;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $account->user);
        $this->assertEquals($user->id, $account->user->id);
    }

    public function test_balance_is_cast_to_integer(): void
    {
        $account = Account::factory()->create(['balance' => 12345]);

        $this->assertIsInt($account->balance);
        $this->assertEquals(12345, $account->balance);
    }

    public function test_balance_in_reais_accessor(): void
    {
        $account = Account::factory()->create();
        $account->balance = 12345; // 123.45 reais

        $this->assertEquals(123.45, $account->balance_in_reais);
    }

    public function test_balance_in_reais_mutator(): void
    {
        $account = Account::factory()->create();
        $account->balance_in_reais = 250.75;

        $this->assertEquals(25075, $account->balance);
    }

    public function test_formatted_balance_attribute(): void
    {
        $account = Account::factory()->create();
        $account->balance = 123456; // 1234.56 reais

        $this->assertEquals('R$ 1.234,56', $account->formatted_balance);
    }

    public function test_formatted_balance_with_zero(): void
    {
        $account = Account::factory()->create(['balance' => 0]);

        $this->assertEquals('R$ 0,00', $account->formatted_balance);
    }

    public function test_balance_is_guarded_from_mass_assignment(): void
    {
        $user = User::factory()->create();
        
        $account = Account::create([
            'user_id' => $user->id,
            'balance' => 99999, // Should be ignored
        ]);

        // Balance should be 0 (default), not 99999
        $this->assertEquals(0, $account->balance);
    }

    public function test_account_can_be_soft_deleted(): void
    {
        $account = Account::factory()->create();
        $accountId = $account->id;

        $account->delete();

        $this->assertSoftDeleted('accounts', ['id' => $accountId]);
        $this->assertNotNull($account->deleted_at);
    }

    public function test_soft_deleted_account_can_be_restored(): void
    {
        $account = Account::factory()->create();
        $account->delete();

        $account->restore();

        $this->assertNull($account->deleted_at);
        $this->assertDatabaseHas('accounts', [
            'id' => $account->id,
            'deleted_at' => null,
        ]);
    }

    public function test_account_has_timestamps(): void
    {
        $account = Account::factory()->create();

        $this->assertNotNull($account->created_at);
        $this->assertNotNull($account->updated_at);
    }
}