<?php

use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/', function () {
    return Inertia::render('welcome', [
        'canRegister' => Features::enabled(Features::registration()),
    ]);
})->name('home');
Route::redirect('/dashboard', '/wallet')->name('dashboard');


Route::middleware(['auth', 'verified'])->group(function () {
    // Wallet routes
    Route::prefix('wallet')->name('wallet.')->group(function () {
        Route::get('/', [WalletController::class, 'index'])->name('dashboard');
        Route::get('/deposit', [WalletController::class, 'depositForm'])->name('deposit');
        Route::post('/deposit', [WalletController::class, 'deposit'])
            ->middleware(['throttle:60,60', 'idempotency'])
            ->name('deposit.store');
        Route::get('/transfer', [WalletController::class, 'transferForm'])->name('transfer');
        Route::post('/transfer', [WalletController::class, 'transfer'])
            ->middleware(['throttle:60,60', 'idempotency'])
            ->name('transfer.store');
        Route::get('/transactions', [WalletController::class, 'transactions'])->name('transactions.index');
        Route::get('/transactions/{transaction}', [WalletController::class, 'show'])->name('transactions.show');
    });
});

require __DIR__.'/settings.php';
