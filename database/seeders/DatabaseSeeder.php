<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Always seed system account first
        $this->call(SystemAccountSeeder::class);

        // Seed development wallet data only in local environment
        if (app()->environment('local')) {
            $this->call(WalletDevSeeder::class);
        }
    }
}
