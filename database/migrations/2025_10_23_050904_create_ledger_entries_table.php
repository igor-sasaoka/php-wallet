<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')
                ->constrained('ledger_transactions')
                ->restrictOnDelete();
            $table->foreignId('account_id')
                ->constrained('accounts')
                ->restrictOnDelete();
            $table->bigInteger('amount');
            $table->timestamps();

            // Performance indexes
            $table->index('transaction_id');
            $table->index('account_id');
            $table->index(['account_id', 'created_at']);
        });

        // Add check constraint for amount != 0
        // MySQL 8.0.16+ supports check constraints
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT chk_amount_not_zero CHECK (amount <> 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
