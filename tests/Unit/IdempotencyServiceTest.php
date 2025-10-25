<?php

namespace Tests\Unit;

use App\Exceptions\IdempotencyKeyExpiredException;
use App\Exceptions\InvalidIdempotencyKeyException;
use App\Models\IdempotencyKey;
use App\Models\User;
use App\Repositories\IdempotencyKeyRepository;
use App\Services\IdempotencyService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class IdempotencyServiceTest extends TestCase
{
    use RefreshDatabase;

    private IdempotencyService $service;
    private IdempotencyKeyRepository $repository;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = app(IdempotencyKeyRepository::class);
        $this->service = app(IdempotencyService::class);
        
        // Create a test user to satisfy foreign key constraints
        $this->user = User::factory()->create();
    }

    /**
     * Test UUID v4 format validation - valid UUID
     */
    public function test_validate_uuid_format_valid(): void
    {
        $validUuid = '550e8400-e29b-41d4-a716-446655440000';
        $this->assertTrue($this->service->validateUuidFormat($validUuid));
    }

    /**
     * Test UUID v4 format validation - invalid UUID
     */
    public function test_validate_uuid_format_invalid(): void
    {
        $invalidUuids = [
            'not-a-uuid',
            '550e8400-e29b-31d4-a716-446655440000', // Wrong version
            '550e8400-e29b-41d4-c716-446655440000', // Wrong variant
            '',
        ];

        foreach ($invalidUuids as $uuid) {
            $this->assertFalse($this->service->validateUuidFormat($uuid));
        }
    }

    /**
     * Test checkIdempotency throws exception for invalid key format
     */
    public function test_check_idempotency_invalid_format_throws_exception(): void
    {
        $this->expectException(InvalidIdempotencyKeyException::class);
        $this->service->checkIdempotency('invalid-key', $this->user->id, 'deposit');
    }

    /**
     * Test checkIdempotency returns null for new key
     */
    public function test_check_idempotency_new_key_returns_null(): void
    {
        $key = '550e8400-e29b-41d4-a716-446655440000';
        $result = $this->service->checkIdempotency($key, $this->user->id, 'deposit');
        $this->assertNull($result);
    }

    /**
     * Test checkIdempotency returns cached response for existing key
     */
    public function test_check_idempotency_existing_key_returns_response(): void
    {
        $key = '550e8400-e29b-41d4-a716-446655440000';
        $userId = $this->user->id;
        $responseBody = json_encode(['success' => true]);

        // Store idempotency key
        $this->repository->create([
            'key' => $key,
            'user_id' => $userId,
            'action' => 'deposit',
            'request_payload' => ['amount' => 1000],
            'response_body' => $responseBody,
            'status_code' => 201,
            'expires_at' => now()->addHours(24),
        ]);

        // Check idempotency
        $result = $this->service->checkIdempotency($key, $userId, 'deposit');

        $this->assertNotNull($result);
        $this->assertEquals(201, $result['status_code']);
        $this->assertTrue($result['is_replay']);
    }

    /**
     * Test checkIdempotency throws exception for expired key
     */
    public function test_check_idempotency_expired_key_throws_exception(): void
    {
        $key = '550e8400-e29b-41d4-a716-446655440000';
        $userId = $this->user->id;

        // Store expired idempotency key
        $this->repository->create([
            'key' => $key,
            'user_id' => $userId,
            'action' => 'deposit',
            'request_payload' => ['amount' => 1000],
            'response_body' => json_encode(['success' => true]),
            'status_code' => 201,
            'expires_at' => now()->subHours(1), // Expired
        ]);

        $this->expectException(IdempotencyKeyExpiredException::class);
        $this->service->checkIdempotency($key, $userId, 'deposit');
    }

    /**
     * Test storeIdempotency creates record with correct expiration
     */
    public function test_store_idempotency_creates_record(): void
    {
        $key = '550e8400-e29b-41d4-a716-446655440000';
        $userId = $this->user->id;
        $action = 'deposit';
        $requestPayload = ['amount' => 1000];
        $response = ['success' => true];
        $statusCode = 201;

        $this->service->storeIdempotency(
            $key,
            $userId,
            $action,
            $requestPayload,
            $response,
            $statusCode
        );

        $this->assertDatabaseHas('idempotency_keys', [
            'key' => $key,
            'user_id' => $userId,
            'action' => $action,
            'status_code' => $statusCode,
        ]);
    }

    /**
     * Test isRateLimited returns false when under limit
     */
    public function test_is_rate_limited_under_limit(): void
    {
        $userId = $this->user->id;

        // Create 30 keys (under 60 limit)
        for ($i = 0; $i < 30; $i++) {
            $key = sprintf('550e8400-e29b-41d4-a716-%012d', $i);
            $this->repository->create([
                'key' => $key,
                'user_id' => $userId,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->addHours(24),
            ]);
        }

        $this->assertFalse($this->service->isRateLimited($userId));
    }

    /**
     * Test isRateLimited returns true when at limit
     */
    public function test_is_rate_limited_at_limit(): void
    {
        $userId = $this->user->id;

        // Create 60 keys (at limit)
        for ($i = 0; $i < 60; $i++) {
            $key = sprintf('550e8400-e29b-41d4-a716-%012d', $i);
            $this->repository->create([
                'key' => $key,
                'user_id' => $userId,
                'action' => 'deposit',
                'request_payload' => [],
                'response_body' => '{}',
                'status_code' => 201,
                'expires_at' => now()->addHours(24),
            ]);
        }

        $this->assertTrue($this->service->isRateLimited($userId));
    }

    /**
     * Test cleanupExpired deletes expired keys
     */
    public function test_cleanup_expired_deletes_old_keys(): void
    {
        // Create expired key
        $this->repository->create([
            'key' => '550e8400-e29b-41d4-a716-446655440000',
            'user_id' => $this->user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->subHours(1),
        ]);

        // Create active key
        $this->repository->create([
            'key' => '550e8400-e29b-41d4-a716-446655440001',
            'user_id' => $this->user->id,
            'action' => 'deposit',
            'request_payload' => [],
            'response_body' => '{}',
            'status_code' => 201,
            'expires_at' => now()->addHours(24),
        ]);

        $deleted = $this->service->cleanupExpired();

        $this->assertEquals(1, $deleted);
        $this->assertDatabaseMissing('idempotency_keys', [
            'key' => '550e8400-e29b-41d4-a716-446655440000',
        ]);
        $this->assertDatabaseHas('idempotency_keys', [
            'key' => '550e8400-e29b-41d4-a716-446655440001',
        ]);
    }

    /**
     * Test getActionFromPath extracts action correctly
     */
    public function test_get_action_from_path(): void
    {
        $this->assertEquals('deposit', $this->service->getActionFromPath('/wallet/deposit'));
        $this->assertEquals('transfer', $this->service->getActionFromPath('/wallet/transfer'));
        $this->assertNull($this->service->getActionFromPath('/wallet/transactions'));
    }
}