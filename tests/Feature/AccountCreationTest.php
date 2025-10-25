<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_is_automatically_created_on_user_registration(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'newuser@example.com')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($user->account);
        $this->assertEquals(0, $user->account->balance);
    }

    public function test_only_one_account_per_user(): void
    {
        $user = User::factory()->create();
        Account::factory()->create(['user_id' => $user->id]);

        // Attempting to create a second account for the same user should fail
        $this->expectException(\Illuminate\Database\QueryException::class);

        Account::factory()->create(['user_id' => $user->id]);
    }

    public function test_account_creation_fails_if_user_creation_fails(): void
    {
        // Create an existing user with account
        $existingUser = User::factory()->create(['email' => 'existing@example.com']);
        Account::factory()->create(['user_id' => $existingUser->id]);

        $initialUserCount = User::count();
        $initialAccountCount = Account::count();

        // Attempt registration with duplicate email (validation should reject it)
        $response = $this->post(route('register.store'), [
            'name' => 'Duplicate User',
            'email' => 'existing@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        // Should have validation errors
        $response->assertSessionHasErrors('email');

        // No new user or account should be created
        $this->assertEquals($initialUserCount, User::count());
        $this->assertEquals($initialAccountCount, Account::count());
    }

    public function test_user_cannot_be_deleted_if_account_exists(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        // Attempting to delete user should fail due to foreign key constraint
        $this->expectException(\Illuminate\Database\QueryException::class);

        $user->delete();
    }

    public function test_account_soft_delete_preserves_record(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);
        $accountId = $account->id;

        $account->delete();

        // Account should be soft deleted
        $this->assertSoftDeleted('accounts', ['id' => $accountId]);
        
        // Account should still be accessible via withTrashed
        $deletedAccount = Account::withTrashed()->find($accountId);
        $this->assertNotNull($deletedAccount);
        $this->assertNotNull($deletedAccount->deleted_at);
    }

    public function test_soft_deleted_account_can_be_restored(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $account->delete();
        $account->restore();

        $this->assertDatabaseHas('accounts', [
            'id' => $account->id,
            'deleted_at' => null,
        ]);
    }

    public function test_account_has_correct_foreign_key_relationship(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->assertEquals($user->id, $account->user_id);
        $this->assertEquals($user->id, $account->user->id);
        $this->assertEquals($account->id, $user->account->id);
    }

    public function test_account_balance_defaults_to_zero(): void
    {
        $user = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $user->id]);

        $this->assertEquals(0, $account->balance);
        $this->assertEquals(0.0, $account->balance_in_reais);
    }

    public function test_multiple_users_can_have_accounts(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $user3 = User::factory()->create();

        $account1 = Account::factory()->create(['user_id' => $user1->id]);
        $account2 = Account::factory()->create(['user_id' => $user2->id]);
        $account3 = Account::factory()->create(['user_id' => $user3->id]);

        $this->assertEquals(3, Account::count());
        $this->assertEquals($user1->id, $account1->user_id);
        $this->assertEquals($user2->id, $account2->user_id);
        $this->assertEquals($user3->id, $account3->user_id);
    }

    public function test_transaction_rollback_on_account_creation_failure(): void
    {
        $initialUserCount = User::count();
        $initialAccountCount = Account::count();

        try {
            DB::transaction(function () {
                $user = User::factory()->create();
                
                // Force an exception during account creation
                throw new \Exception('Simulated account creation failure');
            });
        } catch (\Exception $e) {
            // Expected exception
        }

        // Transaction should have rolled back - no new records
        $this->assertEquals($initialUserCount, User::count());
        $this->assertEquals($initialAccountCount, Account::count());
    }

    public function test_account_cannot_be_created_without_user_id(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        Account::factory()->create(['user_id' => null]);
    }

    public function test_account_cannot_be_created_with_invalid_user_id(): void
    {
        $this->expectException(\Illuminate\Database\QueryException::class);

        Account::factory()->create(['user_id' => 999999]);
    }
}