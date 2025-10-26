<?php

namespace App\Providers;

use App\Repositories\AccountRepository;
use App\Repositories\AccountRepositoryInterface;
use App\Repositories\IdempotencyKeyRepository;
use App\Repositories\IdempotencyKeyRepositoryInterface;
use App\Repositories\LedgerEntryRepository;
use App\Repositories\LedgerEntryRepositoryInterface;
use App\Repositories\LedgerTransactionRepository;
use App\Repositories\LedgerTransactionRepositoryInterface;
use App\Repositories\UserRepository;
use App\Repositories\UserRepositoryInterface;
use App\Services\IdempotencyService;
use App\Services\IdempotencyServiceInterface;
use App\Services\LedgerService;
use App\Services\LedgerServiceInterface;
use App\Services\TransactionFormatterService;
use App\Services\TransactionFormatterServiceInterface;
use App\Services\UserService;
use App\Services\UserServiceInterface;
use App\Services\WalletService;
use App\Services\WalletServiceInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Repository bindings
        $this->app->bind(
            AccountRepositoryInterface::class,
            AccountRepository::class
        );

        $this->app->bind(
            UserRepositoryInterface::class,
            UserRepository::class
        );

        $this->app->bind(
            LedgerEntryRepositoryInterface::class,
            LedgerEntryRepository::class
        );

        $this->app->bind(
            LedgerTransactionRepositoryInterface::class,
            LedgerTransactionRepository::class
        );

        $this->app->bind(
            IdempotencyKeyRepositoryInterface::class,
            IdempotencyKeyRepository::class
        );

        // Service bindings
        $this->app->bind(
            LedgerServiceInterface::class,
            LedgerService::class
        );

        $this->app->bind(
            WalletServiceInterface::class,
            WalletService::class
        );

        $this->app->bind(
            UserServiceInterface::class,
            UserService::class
        );

        $this->app->bind(
            IdempotencyServiceInterface::class,
            IdempotencyService::class
        );

        $this->app->bind(
            TransactionFormatterServiceInterface::class,
            TransactionFormatterService::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
