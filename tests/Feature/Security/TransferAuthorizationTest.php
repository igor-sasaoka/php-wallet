<?php

namespace Tests\Feature\Security;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test that authenticated user's transfer always uses their own account as sender
     * regardless of malicious sender account parameters in request.
     */
    public function test_authenticated_user_transfer_always_uses_own_account_as_sender(): void
    {
        // Create three users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 10000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 5000]);
        
        $userC = User::factory()->create();
        $accountC = Account::factory()->create(['user_id' => $userC->id, 'balance' => 2000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Attempt to make a transfer with malicious sender account parameters
        $response = $this->post(route('wallet.transfer.store'), [
            'recipient_account' => $accountC->account_number,
            'amount' => 2000,
            'description' => 'Malicious transfer attempt',
            'sender_account_id' => $accountB->id, // This should be ignored
            'from_account_id' => $accountB->id,   // This should also be ignored
        ]);

        // Assert successful redirect
        $response->assertStatus(302);
        $response->assertSessionHas('success');

        // Refresh models to get updated balances
        $accountA->refresh();
        $accountB->refresh();
        $accountC->refresh();

        // Verify User A's account was debited (their authenticated account)
        $this->assertEquals(8000, $accountA->balance); // 10000 - 2000

        // Verify User C's account was credited
        $this->assertEquals(4000, $accountC->balance); // 2000 + 2000

        // Verify User B's account was NOT affected at all
        $this->assertEquals(5000, $accountB->balance);
    }

    /**
     * Test that various malicious sender account parameters are ignored in transfer requests.
     */
    public function test_transfer_with_sender_account_id_parameter_is_ignored(): void
    {
        // Create users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 10000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 5000]);
        
        $userC = User::factory()->create();
        $accountC = Account::factory()->create(['user_id' => $userC->id, 'balance' => 2000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Test various malicious parameter names that could be used to specify sender account
        $maliciousParams = [
            'sender_account_id' => $accountB->id,
            'senderAccountId' => $accountB->id,
            'from_account_id' => $accountB->id,
            'fromAccountId' => $accountB->id,
            'source_account_id' => $accountB->id,
        ];

        foreach ($maliciousParams as $paramName => $paramValue) {
            $response = $this->post(route('wallet.transfer.store'), array_merge([
                'recipient_account' => $accountC->account_number,
                'amount' => 500,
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
        $accountC->refresh();

        // Verify User A's account was debited for all transfers (5 x 500 = 2500)
        $this->assertEquals(7500, $accountA->balance); // 10000 - 2500

        // Verify User C's account was credited for all transfers (5 x 500 = 2500)
        $this->assertEquals(4500, $accountC->balance); // 2000 + 2500

        // Verify User B's account was completely unaffected
        $this->assertEquals(5000, $accountB->balance);
    }

    /**
     * Test that User A cannot transfer from User B's account via parameter injection.
     */
    public function test_cannot_transfer_from_another_users_account_via_parameter_injection(): void
    {
        // Create users with accounts
        $userA = User::factory()->create();
        $accountA = Account::factory()->create(['user_id' => $userA->id, 'balance' => 10000]);
        
        $userB = User::factory()->create();
        $accountB = Account::factory()->create(['user_id' => $userB->id, 'balance' => 5000]);
        
        $userC = User::factory()->create();
        $accountC = Account::factory()->create(['user_id' => $userC->id, 'balance' => 2000]);

        // Authenticate as User A
        $this->actingAs($userA);

        // Try multiple approaches to force a transfer from User B's account
        $maliciousAttempts = [
            // Direct account ID injection
            ['sender_account_id' => $accountB->id],
            // Various naming conventions
            ['senderAccountId' => $accountB->id],
            ['from_account_id' => $accountB->id],
            ['source_account_id' => $accountB->id],
            // Complex nested structures
            ['data' => ['sender_account_id' => $accountB->id]],
        ];

        foreach ($maliciousAttempts as $attempt) {
            $response = $this->post(route('wallet.transfer.store'), array_merge([
                'recipient_account' => $accountC->account_number,
                'amount' => 1000,
                'description' => 'Attempted malicious transfer',
            ], $attempt));

            // Assert successful redirect (but transfer still goes from User A's account)
            $response->assertStatus(302);
            
            // Clear session data for next iteration
            session()->flush();
        }

        // Refresh models to get updated balances
        $accountA->refresh();
        $accountB->refresh();
        $accountC->refresh();

        // Verify User A's account was debited for all transfers (5 x 1000 = 5000)
        $this->assertEquals(5000, $accountA->balance); // 10000 - 5000

        // Verify User C's account was credited for all transfers (5 x 1000 = 5000)
        $this->assertEquals(7000, $accountC->balance); // 2000 + 5000

        // Verify User B's account was completely unaffected
        $this->assertEquals(5000, $accountB->balance);
    }
}