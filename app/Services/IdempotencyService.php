<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyExpiredException;
use App\Exceptions\InvalidIdempotencyKeyException;
use App\Models\IdempotencyKey;
use App\Repositories\IdempotencyKeyRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class IdempotencyService implements IdempotencyServiceInterface
{
    public function __construct(
        private IdempotencyKeyRepository $repository
    ) {}

    /**
     * Validate UUID v4 format.
     */
    public function validateUuidFormat(string $key): bool
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
        return preg_match($pattern, $key) === 1;
    }

    /**
     * Check if an idempotency key exists and is valid.
     * Returns the stored response if found, null otherwise.
     */
    public function checkIdempotency(string $key, int $userId, string $action): ?array
    {
        Log::info('Checking idempotency', [
            'key' => $key,
            'user_id' => $userId,
            'action' => $action,
            'is_valid_uuid' => $this->validateUuidFormat($key),
        ]);

        // Validate key format
        if (!$this->validateUuidFormat($key)) {
            Log::info('Invalid UUID format, throwing exception', ['key' => $key]);
            throw new InvalidIdempotencyKeyException($key);
        }

        // Find the key in database
        $idempotencyKey = $this->repository->findByKeyAndUser($key, $userId);

        if (!$idempotencyKey) {
            return null; // Key is new
        }

        // Check if key has expired
        if ($idempotencyKey->isExpired()) {
            Log::info('Idempotency key expired', [
                'key' => $key,
                'user_id' => $userId,
                'action' => $action,
                'expired_at' => $idempotencyKey->expires_at,
            ]);
            throw new IdempotencyKeyExpiredException($key);
        }

        // Return cached response
        Log::info('Idempotency: Replaying cached response', [
            'key' => $key,
            'user_id' => $userId,
            'action' => $action,
            'status_code' => $idempotencyKey->status_code,
            'original_timestamp' => $idempotencyKey->created_at,
        ]);

        return [
            'status_code' => $idempotencyKey->status_code,
            'response_body' => $idempotencyKey->getResponse(),
            'is_replay' => true,
        ];
    }

    /**
     * Store an idempotency key with its response.
     */
    public function storeIdempotency(
        string $key,
        int $userId,
        string $action,
        array $requestPayload,
        $response,
        int $statusCode
    ): IdempotencyKey {
        // Serialize response body
        $responseBody = is_string($response) ? $response : json_encode($response);

        // Calculate expiration time
        $expirationHours = 24;
        $expiresAt = now()->addHours($expirationHours);

        // Store in database
        $idempotencyKey = $this->repository->create([
            'key' => $key,
            'user_id' => $userId,
            'action' => $action,
            'request_payload' => $requestPayload,
            'response_body' => $responseBody,
            'status_code' => $statusCode,
            'expires_at' => $expiresAt,
        ]);

        Log::info('Idempotency key stored', [
            'key' => $key,
            'user_id' => $userId,
            'action' => $action,
            'status_code' => $statusCode,
            'expires_at' => $expiresAt,
        ]);

        return $idempotencyKey;
    }

    /**
     * Check if user has exceeded rate limit for idempotency key creation.
     */
    public function isRateLimited(int $userId): bool
    {
        $maxAttempts = config('idempotency.rate_limit.max_attempts', 60);
        $decayMinutes = config('idempotency.rate_limit.decay_minutes', 60);

        $recentCount = $this->repository->countRecentForUser($userId, $decayMinutes);

        return $recentCount >= $maxAttempts;
    }

    /**
     * Clean up expired idempotency keys.
     */
    public function cleanupExpired(): int
    {
        $batchSize = config('idempotency.cleanup.batch_size', 1000);
        $deleted = $this->repository->deleteExpired($batchSize);

        Log::info('Idempotency cleanup completed', [
            'deleted_count' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * Extract idempotency key from request.
     */
    public function extractKeyFromRequest(Request $request): ?string
    {
        $headerName = config('idempotency.header_name', 'Idempotency-Key');
        return $request->header($headerName);
    }

    /**
     * Get the action type from the request path.
     */
    public function getActionFromPath(string $path): ?string
    {
        if (str_contains($path, 'wallet/deposit')) {
            return 'deposit';
        }
        if (str_contains($path, 'wallet/transfer')) {
            return 'transfer';
        }
        return null;
    }
}