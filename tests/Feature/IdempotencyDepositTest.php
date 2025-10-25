<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyDepositTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Account $account;
    private string $idempotencyKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
        $this->idempotencyKey = '550e8400-e29b-41d4-a716-446655440000';
    }

    /**
     * Test successful deposit with idempotency key
     */
    public function test_deposit_with_idempotency_key_succeeds(): void
    {
        $response = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 10000,
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response->assertRedirect('/wallet');
        $this->assertDatabaseHas('idempotency_keys', [
            'key' => $this->idempotencyKey,
            'user_id' => $this->user->id,
            'action' => 'deposit',
            'status_code' => 302, // Redirect status
        ]);
    }

    /**
     * Test duplicate deposit request returns cached response
     */
    public function test_duplicate_deposit_returns_cached_response(): void
    {
        // First request
        $response1 = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 10000,
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $this->account->refresh();
        $balanceAfterFirst = $this->account->balance;

        // Second request with same key
        $response2 = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 10000,
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $this->account->refresh();
        $balanceAfterSecond = $this->account->balance;

        // Balance should not change on second request
        $this->assertEquals($balanceAfterFirst, $balanceAfterSecond);
        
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

        // First deposit
        $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 5000,
            'description' => 'First deposit',
        ], [
            'Idempotency-Key' => $key1,
        ]);

        $this->account->refresh();
        $balanceAfterFirst = $this->account->balance;

        // Second deposit with different key
        $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 3000,
            'description' => 'Second deposit',
        ], [
            'Idempotency-Key' => $key2,
        ]);

        $this->account->refresh();
        $balanceAfterSecond = $this->account->balance;

        // Both transactions should execute
        $this->assertEquals(5000, $balanceAfterFirst);
        $this->assertEquals(8000, $balanceAfterSecond);
    }

    /**
     * Test invalid idempotency key format is rejected
     */
    public function test_invalid_idempotency_key_format_rejected(): void
    {
        $response = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 10000,
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => 'invalid-key-format',
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'message' => 'Invalid idempotency key format. Must be a valid UUID v4.',
        ]);
    }

    /**
     * Test validation error is cached and replayed
     */
    public function test_validation_error_is_cached_and_replayed(): void
    {
        // First request with invalid amount
        $response1 = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 0, // Invalid
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response1->assertStatus(302);

        // Second request with same key should return cached error
        $response2 = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 0,
            'description' => 'Test deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $response2->assertStatus(302);
        $this->assertEquals('true', $response2->headers->get('X-Idempotency-Replay'));
    }

    /**
     * Test rate limiting on idempotency key creation
     */
    public function test_rate_limiting_on_idempotency_keys(): void
    {
        // Create 60 requests (at limit)
        for ($i = 0; $i < 60; $i++) {
            $key = sprintf('550e8400-e29b-41d4-a716-%012d', $i);
            $this->actingAs($this->user)->post('/wallet/deposit', [
                'amount' => 100,
                'description' => 'Test',
            ], [
                'Idempotency-Key' => $key,
            ]);
        }

        // 61st request should be rate limited
        $response = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 100,
            'description' => 'Test',
        ], [
            'Idempotency-Key' => '550e8400-e29b-41d4-a716-446655440099',
        ]);

        $response->assertStatus(429);
        $response->assertJson([
            'message' => 'Too many requests. Please try again later.',
        ]);
    }

    /**
     * Test deposit without idempotency key still works
     */
    public function test_deposit_without_idempotency_key_works(): void
    {
        $response = $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 10000,
            'description' => 'Test deposit',
        ]);

        $response->assertRedirect('/wallet');
        
        $this->account->refresh();
        $this->assertEquals(10000, $this->account->balance);
    }

    /**
     * Test idempotency key is user-scoped
     */
    public function test_idempotency_key_is_user_scoped(): void
    {
        $user2 = User::factory()->create();
        $account2 = Account::factory()->create(['user_id' => $user2->id]);

        // First user makes deposit
        $this->actingAs($this->user)->post('/wallet/deposit', [
            'amount' => 5000,
            'description' => 'User 1 deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);
       
        $this->user->refresh();
        $this->assertEquals($this->user->account->balance, 5000);

        // Second user tries to use same key
        $response = $this->actingAs($user2)->post('/wallet/deposit', [
            'amount' => 3000,
            'description' => 'User 2 deposit',
        ], [
            'Idempotency-Key' => $this->idempotencyKey,
        ]);

        $user2->refresh();
        $this->assertEquals($user2->account->balance, 3000);

        // Should create new transaction, not replay
        $response->assertRedirect('/wallet');
        $this->assertFalse($response->headers->has('X-Idempotency-Replay'));

        $this->account->refresh();
        $account2->refresh();

        $this->assertEquals(5000, $this->account->balance);
        $this->assertEquals(3000, $account2->balance);
    }
}