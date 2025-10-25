<?php

namespace App\Repositories;

use App\Models\IdempotencyKey;
use Illuminate\Database\Eloquent\Collection;

interface IdempotencyKeyRepositoryInterface
{
    /**
     * Find an idempotency key by key and user ID.
     *
     * @param string $key
     * @param int $userId
     * @return IdempotencyKey|null
     */
    public function findByKeyAndUser(string $key, int $userId): ?IdempotencyKey;

    /**
     * Create a new idempotency key record.
     *
     * @param array $data
     * @return IdempotencyKey
     */
    public function create(array $data): IdempotencyKey;

    /**
     * Update an existing idempotency key record.
     *
     * @param string $key
     * @param array $data
     * @return bool
     */
    public function update(string $key, array $data): bool;

    /**
     * Delete expired idempotency keys in batches.
     *
     * @param int $batchSize
     * @return int
     */
    public function deleteExpired(int $batchSize = 1000): int;

    /**
     * Count recent idempotency keys for a user.
     *
     * @param int $userId
     * @param int $minutes
     * @return int
     */
    public function countRecentForUser(int $userId, int $minutes = 60): int;

    /**
     * Get all expired keys (for cleanup).
     *
     * @param int $limit
     * @return Collection
     */
    public function getExpired(int $limit = 1000): Collection;

    /**
     * Delete a specific idempotency key.
     *
     * @param string $key
     * @return bool
     */
    public function delete(string $key): bool;

    /**
     * Check if a key exists and is active for a user.
     *
     * @param string $key
     * @param int $userId
     * @return bool
     */
    public function existsAndActive(string $key, int $userId): bool;
}