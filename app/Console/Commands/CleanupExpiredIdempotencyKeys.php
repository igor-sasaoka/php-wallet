<?php

namespace App\Console\Commands;

use App\Services\IdempotencyService;
use Illuminate\Console\Command;

class CleanupExpiredIdempotencyKeys extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'idempotency:cleanup {--batch-size=1000 : Number of records to delete per batch}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up expired idempotency keys from the database';

    /**
     * Execute the console command.
     */
    public function handle(IdempotencyService $idempotencyService): int
    {
        $this->info('Starting idempotency key cleanup...');

        try {
            $deleted = $idempotencyService->cleanupExpired();

            $this->info("Successfully deleted {$deleted} expired idempotency keys.");

            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Error during cleanup: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}