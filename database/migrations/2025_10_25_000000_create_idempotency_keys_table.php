<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id(); 
            $table->string('key', 255);
            $table->unsignedBigInteger('user_id');
            $table->string('action', 50);
            $table->json('request_payload');
            $table->longText('response_body');
            $table->unsignedSmallInteger('status_code');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('expires_at');

            // Foreign key constraint
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');

            // Unique compound index - same key can be used by different users
            $table->unique(['key', 'user_id'], 'unique_key_per_user');
            
            // Indexes for efficient queries
            $table->index(['user_id', 'created_at'], 'idx_user_created');
            $table->index('expires_at', 'idx_expires_at');
            $table->index('action', 'idx_action');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};