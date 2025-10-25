<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyExpiredException;
use App\Exceptions\InvalidIdempotencyKeyException;
use App\Models\IdempotencyKey;
use Illuminate\Http\Request;

interface IdempotencyServiceInterface
{
    /**
     * Validate UUID v4 format.
     *
     * @param string $key
     * @return bool
     */
    public function validateUuidFormat(string $key): bool;

    /**
     * Check if an idempotency key exists and is valid.
     * Returns the stored response if found, null otherwise.
     *
     * @param string $key
     * @param int $userId
     * @param string $action
     * @return array|null
     * @throws InvalidIdempotencyKeyException
     * @throws IdempotencyKeyExpiredException
     */
    public function checkIdempotency(string $key, int $userId, string $action): ?array;

    /**
     * Store an idempotency key with its response.
     *
     * @param string $key
     * @param int $userId
     * @param string $action
     * @param array $requestPayload
     * @param mixed $response
     * @param int $statusCode
     * @return IdempotencyKey
     */
    public function storeIdempotency(
        string $key,
        int $userId,
        string $action,
        array $requestPayload,
        array $outcomeMetadata,
        int $statusCode
    ): IdempotencyKey;

    /**
     * Check if user has exceeded rate limit for idempotency key creation.
     *
     * @param int $userId
     * @return bool
     */
    public function isRateLimited(int $userId): bool;

    /**
     * Clean up expired idempotency keys.
     *
     * @return int
     */
    public function cleanupExpired(): int;

    /**
     * Extract idempotency key from request.
     *
     * @param Request $request
     * @return string|null
     */
    public function extractKeyFromRequest(Request $request): ?string;

    /**
     * Get the action type from the request path.
     *
     * @param string $path
     * @return string|null
     */
    public function getActionFromPath(string $path): ?string;
}