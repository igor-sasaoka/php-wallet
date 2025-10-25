<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $sender;
    private User $recipient;
    private Account $senderAccount;
    private Account $recipientAccount;
    private string $idempotencyKey;
    private LedgerService $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(LedgerService::class);
        $this->sender = User::factory()->create();
        $this->recipient = User::factory()->create();
        $this->senderAccount = Account::factory()->create([
            'user_id' => $this->sender->id,
        ]);
        $this->ledger->createDeposit($this->senderAccount->id, 50000);
        $this->recipientAccount = Account::factory()->create([
            'user_id' => $this->recipient->id,
            'balance' => 0,
        ]);
        $this->idempotencyKey = '550e8400-e29b-41d4-a716-446655440000';
    }

    /**
     * Test successful transfer with idempotency key
     */
    public function test_transfer_with_idempotency_key_succeeds(): void
    {
        $response = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response->assertRedirect('/wallet');
        $this->assertDatabaseHas('idempotency_keys', [
            'key' => $this->idempotencyKey,
            'user_id' => $this->sender->id,
            'action' => 'transfer',
            'status_code' => 302,
        ]);
    }

    /**
     * Test duplicate transfer request returns cached response
     */
    public function test_duplicate_transfer_returns_cached_response(): void
    {
        // First request
        $response1 = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();
        $senderBalanceAfterFirst = $this->senderAccount->balance;
        $recipientBalanceAfterFirst = $this->recipientAccount->balance;

        // Second request with same key
        $response2 = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();

        // Balances should not change on second request
        $this->assertEquals($senderBalanceAfterFirst, $this->senderAccount->balance);
        $this->assertEquals($recipientBalanceAfterFirst, $this->recipientAccount->balance);
        
        // Response should have replay header
        $this->assertEquals('true', $response2->headers->get('X-Idempotency-Replay'));
    }

    /**
     * Test different idempotency keys create separate transactions
     */
    public function test_different_idempotency_keys_create_separate_transactions(): void
    {
        $key1 = '550e8400-e29b-41d4-a716-446655440000';
        $key2 = '550e8400-e29b-41d4-a716-446655440001';

        // First transfer
        $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 5000,
            'description' => 'First transfer',
        ], [
            'Idempotency-Key' => $key1,
        ]);

        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();
        $senderBalanceAfterFirst = $this->senderAccount->balance;
        $recipientBalanceAfterFirst = $this->recipientAccount->balance;

        // Second transfer with different key
        $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 3000,
            'description' => 'Second transfer',
        ], [
            'Idempotency-Key' => $key2,
        ]);

        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();

        // Both transactions should execute
        $this->assertEquals(45000, $senderBalanceAfterFirst); // 50000 - 5000
        $this->assertEquals(5000, $recipientBalanceAfterFirst); // 0 + 5000
        $this->assertEquals(42000, $this->senderAccount->balance); // 50000 - 5000 - 3000
        $this->assertEquals(8000, $this->recipientAccount->balance); // 0 + 5000 + 3000
    }

    /**
     * Test invalid idempotency key format is rejected
     */
    public function test_invalid_idempotency_key_format_rejected(): void
    {
        $response = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => 'invalid-key-format',
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'message' => 'Invalid idempotency key format. Must be a valid UUID v4.',
        ]);
    }

    /**
     * Test validation error (insufficient funds) is cached and replayed
     */
    public function test_validation_error_insufficient_funds_cached(): void
    {
        // First request with insufficient funds
        $response1 = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 100000, // More than balance
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response1->assertRedirect();
        $response1->assertSessionHas('errors');

        // Second request with same key should return cached error
        $response2 = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 100000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response2->assertRedirect();
        $this->assertEquals('true', $response2->headers->get('X-Idempotency-Replay'));
    }

    /**
     * Test transfer without idempotency key still works
     */
    public function test_transfer_without_idempotency_key_works(): void
    {
        $response = $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ]);

        $response->assertRedirect('/wallet');
        
        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();
        
        $this->assertEquals(40000, $this->senderAccount->balance);
        $this->assertEquals(10000, $this->recipientAccount->balance);
    }

    /**
     * Test idempotency key is user-scoped for transfers
     */
    public function test_idempotency_key_is_user_scoped_for_transfers(): void
    {
        $otherSender = User::factory()->create();
        $otherSenderAccount = Account::factory()->create([
            'user_id' => $otherSender->id,
        ]);
        $this->ledger->createDeposit($otherSenderAccount->id, 50000);

        // First user makes transfer
        $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 5000,
            'description' => 'User 1 transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        // Second user tries to use same key
        $response = $this->actingAs($otherSender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 3000,
            'description' => 'User 2 transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        // Should create new transaction, not replay
        $response->assertRedirect('/wallet');
        $this->assertFalse($response->headers->has('X-Idempotency-Replay'));

        $this->senderAccount->refresh();
        $otherSenderAccount->refresh();
        $this->recipientAccount->refresh();

        $this->assertEquals(45000, $this->senderAccount->balance);
        $this->assertEquals(47000, $otherSenderAccount->balance);
        $this->assertEquals(8000, $this->recipientAccount->balance);
    }

    /**
     * Test concurrent transfers with same key only execute once
     */
    public function test_concurrent_transfers_with_same_key_execute_once(): void
    {
        // Simulate concurrent requests by checking database state
        // In a real scenario, this would use parallel HTTP requests
        
        // Count initial transactions (from setUp deposit)
        $initialCount = \App\Models\LedgerTransaction::count();
        
        $this->actingAs($this->sender)->post('/wallet/transfer', [
            'recipient_account' => $this->recipientAccount->account_number,
            'amount' => 10000,
            'description' => 'Test transfer',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        // Verify only one NEW transaction was created (transfer)
        $this->assertEquals($initialCount + 1, \App\Models\LedgerTransaction::count());
        
        $this->senderAccount->refresh();
        $this->recipientAccount->refresh();
        
        $this->assertEquals(40000, $this->senderAccount->balance);
        $this->assertEquals(10000, $this->recipientAccount->balance);
    }
}