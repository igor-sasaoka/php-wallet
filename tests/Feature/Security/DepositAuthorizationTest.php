<?php

namespace Tests\Feature\Security;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepositAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that authenticated user's deposit always uses their own account
     * regardless of malicious account_id parameter in request.
     */
    public function test_authenticated_user_deposit_uses_own_account_ignoring_malicious_account_id(): void
    {
        // Create two users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 5000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 10000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Attempt to make a deposit with malicious account_id parameter
        $response = $this->post(route('wallet.deposit.store'), [
            'amount' => 2000,
            'description' => 'Malicious deposit attempt',
            'account_id' => $accountB->id, // This should be ignored
        ]);

        // Assert successful redirect
        $response->assertStatus(302);
        $response->assertSessionHas('success');

        // Refresh models to get updated balances
        $accountA->refresh();
        $accountB->refresh();

        // Verify User A's account was credited (their authenticated account)
        $this->assertEquals(7000, $accountA->balance); // 5000 + 2000

        // Verify User B's account was NOT affected
        $this->assertEquals(10000, $accountB->balance);
    }

    /**
     * Test that various malicious account ID parameters are ignored in deposit requests.
     */
    public function test_deposit_with_account_id_parameter_is_ignored(): void
    {
        // Create users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 5000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 10000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Test various malicious parameter names that could be used to specify account
        $maliciousParams = [
            'account_id' => $accountB->id,
            'accountId' => $accountB->id,
            'from_account_id' => $accountB->id,
            'fromAccountId' => $accountB->id,
            'source_account_id' => $accountB->id,
        ];

        foreach ($maliciousParams as $paramName => $paramValue) {
            $response = $this->post(route('wallet.deposit.store'), array_merge([
                'amount' => 1000,
                'description' => "Test with {$paramName}",
            ], [$paramName => $paramValue]));

            // Assert successful redirect for each attempt
            $response->assertStatus(302);
            
            // Clear session data for next iteration
            session()->flush();
        }

        // Refresh models to get updated balances
        $accountA->refresh();
        $accountB->refresh();

        // Verify User A's account was credited for all deposits (5 x 1000 = 5000)
        $this->assertEquals(10000, $accountA->balance); // 5000 + 5000

        // Verify User B's account was NOT affected
        $this->assertEquals(10000, $accountB->balance);
    }

    /**
     * Test that User A cannot deposit to User B's account via parameter injection.
     */
    public function test_cannot_deposit_to_another_users_account_via_parameter_injection(): void
    {
        // Create two users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 5000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 10000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Try multiple approaches to force a deposit to User B's account
        $maliciousAttempts = [
            // Direct account ID injection
            ['account_id' => $accountB->id],
            // Complex nested structures
            ['data' => ['account_id' => $accountB->id]],
        ];

        foreach ($maliciousAttempts as $attempt) {
            $response = $this->post(route('wallet.deposit.store'), array_merge([
                'amount' => 1500,
                'description' => 'Attempted malicious deposit',
            ], $attempt));

            // Assert successful redirect (but deposit still goes to User A's account)
            $response->assertStatus(302);
            
            // Clear session data for next iteration
            session()->flush();
        }

        // Refresh models to get updated balances
        $accountA->refresh();
        $accountB->refresh();

        // Verify User A's account was credited for all deposits (2 x 1500 = 3000) + 5000
        $this->assertEquals(8000, $accountA->balance); 

        // Verify User B's account was completely unaffected
        $this->assertEquals(10000, $accountB->balance);
    }
}namespace Tests\Feature\Security;