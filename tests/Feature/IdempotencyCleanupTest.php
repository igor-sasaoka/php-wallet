<?php

namespace Tests\Feature;

use App\Models\IdempotencyKey;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyCleanupTest extends TestCase
{
    use RefreshDatabase;

    private IdempotencyService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(IdempotencyService::class);
    }

    /**
     * Test cleanup command deletes expired keys
     */
    public function test_cleanup_command_deletes_expired_keys(): void
    {
        // Create a user for foreign key constraint
        $user = User::factory()->create();
        
        // Create expired keys
        for ($i = 0; $i < 5; $i++) {
            IdempotencyKey::create([
                'key' => sprintf('550e8400-e29b-41d4-a716-%012d', $i),
                'user_id' => $user->id,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->subHours(25), // Expired
            ]);
        }

        // Create active keys
        for ($i = 5; $i < 10; $i++) {
            IdempotencyKey::create([
                'key' => sprintf('550e8400-e29b-41d4-a716-%012d', $i),
                'user_id' => $user->id,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->addHours(24), // Active
            ]);
        }

        $this->assertDatabaseCount('idempotency_keys', 10);

        // Run cleanup
        $deleted = $this->service->cleanupExpired();

        $this->assertEquals(5, $deleted);
        $this->assertDatabaseCount('idempotency_keys', 5);

        // Verify only active keys remain
        for ($i = 5; $i < 10; $i++) {
            $this->assertDatabaseHas('idempotency_keys', [
                'key' => sprintf('550e8400-e29b-41d4-a716-%012d', $i),
            ]);
        }
    }

    /**
     * Test expired key cannot be replayed
     */
    public function test_expired_key_cannot_be_replayed(): void
    {
        $user = User::factory()->create();
        $key = '550e8400-e29b-41d4-a716-446655440000';

        IdempotencyKey::create([
            'key' => $key,
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => ['amount' => 1000],
            'response_body' => json_encode(['success' => true]),
            'status_code' => 201,
            'expires_at' => now()->subHours(1), // Expired
        ]);

        $this->expectException(\App\Exceptions\IdempotencyKeyExpiredException::class);
        $this->service->checkIdempotency($key, $user->id, 'deposit');
    }

    /**
     * Test expired key is treated as new request
     */
    public function test_expired_key_treated_as_new_request(): void
    {
        $user = User::factory()->create();
        $key = '550e8400-e29b-41d4-a716-446655440000';

        // Create expired key
        IdempotencyKey::create([
            'key' => $key,
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => ['amount' => 1000],
            'response_body' => json_encode(['success' => true]),
            'status_code' => 201,
            'expires_at' => now()->subHours(1), // Expired
        ]);

        // Cleanup
        $this->service->cleanupExpired();

        // Verify key is deleted
        $this->assertDatabaseMissing('idempotency_keys', [
            'key' => $key,
        ]);

        // New request with same key should be treated as new
        $result = $this->service->checkIdempotency($key, 1, 'deposit');
        $this->assertNull($result);
    }

    /**
     * Test cleanup handles large batches
     */
    public function test_cleanup_handles_large_batches(): void
    {
        $user = User::factory()->create();
        
        // Create 2500 expired keys
        for ($i = 0; $i < 2500; $i++) {
            IdempotencyKey::create([
                'key' => sprintf('550e8400-e29b-41d4-a716-%012d', $i),
                'user_id' => $user->id,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->subHours(25),
            ]);
        }

        $this->assertDatabaseCount('idempotency_keys', 2500);

        // Run cleanup with default batch size (1000)
        $deleted = $this->service->cleanupExpired();

        $this->assertEquals(2500, $deleted);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    /**
     * Test cleanup preserves keys expiring in future
     */
    public function test_cleanup_preserves_future_expiring_keys(): void
    {
        $user = User::factory()->create();
        
        // Create key expiring in 1 hour
        IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440000',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->addHour(),
        ]);

        // Create key expiring in 23 hours
        IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440001',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->addHours(23),
        ]);

        $deleted = $this->service->cleanupExpired();

        $this->assertEquals(0, $deleted);
        $this->assertDatabaseCount('idempotency_keys', 2);
    }

    /**
     * Test cleanup with mixed expired and active keys
     */
    public function test_cleanup_with_mixed_keys(): void
    {
        $user = User::factory()->create();
        
        // Create 10 expired keys
        for ($i = 0; $i < 10; $i++) {
            IdempotencyKey::create([
                'key' => sprintf('550e8400-e29b-41d4-a716-000000%06d', $i),
                'user_id' => $user->id,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->subHours(25),
            ]);
        }

        // Create 20 active keys
        for ($i = 10; $i < 30; $i++) {
            IdempotencyKey::create([
                'key' => sprintf('550e8400-e29b-41d4-a716-000000%06d', $i),
                'user_id' => $user->id,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->addHours(24),
            ]);
        }

        $this->assertDatabaseCount('idempotency_keys', 30);

        $deleted = $this->service->cleanupExpired();

        $this->assertEquals(10, $deleted);
        $this->assertDatabaseCount('idempotency_keys', 20);
    }

    /**
     * Test idempotency key model isExpired method
     */
    public function test_idempotency_key_is_expired_method(): void
    {
        $user = User::factory()->create();
        
        $expiredKey = IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440000',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->subHours(1),
        ]);

        $activeKey = IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440001',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->addHours(24),
        ]);

        $this->assertTrue($expiredKey->isExpired());
        $this->assertFalse($activeKey->isExpired());
    }

    /**
     * Test idempotency key scopes
     */
    public function test_idempotency_key_scopes(): void
    {
        $user = User::factory()->create();
        
        // Create expired key
        IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440000',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->subHours(1),
        ]);

        // Create active key
        IdempotencyKey::create([
            'key' => '550e8400-e29b-41d4-a716-446655440001',
            'user_id' => $user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->addHours(24),
        ]);

        // Test active scope
        $this->assertEquals(1, IdempotencyKey::active()->count());

        // Test expired scope
        $this->assertEquals(1, IdempotencyKey::expired()->count());

        // Test forUser scope
        $this->assertEquals(2, IdempotencyKey::forUser($user->id)->count());

        // Test forAction scope
        $this->assertEquals(2, IdempotencyKey::forAction('deposit')->count());
    }
}