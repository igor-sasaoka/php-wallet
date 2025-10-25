<?php

namespace App\Repositories;

use App\Models\IdempotencyKey;
use Illuminate\Support\Carbon;

class IdempotencyKeyRepository implements IdempotencyKeyRepositoryInterface
{
    /**
     * Find an idempotency key by key and user ID.
     */
    public function findByKeyAndUser(string $key, int $userId): ?IdempotencyKey
    {
        return IdempotencyKey::where('key', $key)
            ->where('user_id', $userId)
            ->first();
    }

    /**
     * Create a new idempotency key record.
     */
    public function create(array $data): IdempotencyKey
    {
        return IdempotencyKey::create($data);
    }

    /**
     * Update an existing idempotency key record.
     */
    public function update(string $key, array $data): bool
    {
        return IdempotencyKey::where('key', $key)->update($data) > 0;
    }

    /**
     * Delete expired idempotency keys in batches.
     */
    public function deleteExpired(int $batchSize = 1000): int
    {
        $deleted = 0;
        
        while (true) {
            $count = IdempotencyKey::expired()
                ->limit($batchSize)
                ->delete();
            
            if ($count === 0) {
                break;
            }
            
            $deleted += $count;
        }
        
        return $deleted;
    }

    /**
     * Count recent idempotency keys for a user.
     */
    public function countRecentForUser(int $userId, int $minutes = 60): int
    {
        return IdempotencyKey::forUser($userId)
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->count();
    }

    /**
     * Get all expired keys (for cleanup).
     */
    public function getExpired(int $limit = 1000): \Illuminate\Database\Eloquent\Collection
    {
        return IdempotencyKey::expired()
            ->limit($limit)
            ->get();
    }

    /**
     * Delete a specific idempotency key.
     */
    public function delete(string $key): bool
    {
        return IdempotencyKey::where('key', $key)->delete() > 0;
    }

    /**
     * Check if a key exists and is active for a user.
     */
    public function existsAndActive(string $key, int $userId): bool
    {
        return IdempotencyKey::where('key', $key)
            ->where('user_id', $userId)
            ->active()
            ->exists();
    }
}