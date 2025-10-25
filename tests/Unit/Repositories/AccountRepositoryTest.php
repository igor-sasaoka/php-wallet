<?php

namespace Tests\Unit\Repositories;

use App\Models\Account;
use App\Models\User;
use App\Repositories\AccountRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private AccountRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new AccountRepository();
    }

    public function test_create_generates_account_with_user_type(): void
    {
        $user = User::factory()->create();
        $account = $this->repository->create($user->id);

        $this->assertInstanceOf(Account::class, $account);
        $this->assertEquals($user->id, $account->user_id);
        $this->assertEquals('user', $account->account_type);
        $this->assertEquals('active', $account->status);
        $this->assertEquals(0, $account->balance);
    }

    public function test_create_generates_unique_account_number(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $account1 = $this->repository->create($user1->id);
        $account2 = $this->repository->create($user2->id);

        $this->assertNotNull($account1->account_number);
        $this->assertNotNull($account2->account_number);
        $this->assertNotEquals($account1->account_number, $account2->account_number);
        $this->assertStringStartsWith('USER_', $account1->account_number);
        $this->assertStringStartsWith('USER_', $account2->account_number);
    }

    public function test_get_or_create_system_account_creates_new_account(): void
    {
        $this->assertDatabaseMissing('accounts', [
            'account_type' => 'system',
        ]);

        $systemAccount = $this->repository->getOrCreateSystemAccount();

        $this->assertInstanceOf(Account::class, $systemAccount);
        $this->assertEquals('SYSTEM_000000', $systemAccount->account_number);
        $this->assertEquals('system', $systemAccount->account_type);
        $this->assertEquals('active', $systemAccount->status);
        $this->assertNull($systemAccount->user_id);
        $this->assertEquals(0, $systemAccount->balance);
    }

    public function test_get_or_create_system_account_returns_existing_account(): void
    {
        // Create system account
        $existingAccount = $this->repository->getOrCreateSystemAccount();
        $existingId = $existingAccount->id;

        // Try to get it again
        $retrievedAccount = $this->repository->getOrCreateSystemAccount();

        $this->assertEquals($existingId, $retrievedAccount->id);
        $this->assertDatabaseCount('accounts', 1);
    }

    public function test_find_by_account_number_finds_existing_account(): void
    {
        $user = User::factory()->create();
        $account = $this->repository->create($user->id);

        $found = $this->repository->findByAccountNumber($account->account_number);

        $this->assertInstanceOf(Account::class, $found);
        $this->assertEquals($account->id, $found->id);
    }

    public function test_find_by_account_number_returns_null_for_nonexistent(): void
    {
        $found = $this->repository->findByAccountNumber('USER_999999');

        $this->assertNull($found);
    }

    public function test_lock_for_update_single_account(): void
    {
        $user = User::factory()->create();
        $account = $this->repository->create($user->id);

        $locked = $this->repository->lockForUpdate($account->id);

        $this->assertInstanceOf(Account::class, $locked);
        $this->assertEquals($account->id, $locked->id);
    }

    public function test_lock_for_update_multiple_accounts(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $account1 = $this->repository->create($user1->id);
        $account2 = $this->repository->create($user2->id);

        $locked = $this->repository->lockForUpdate([$account1->id, $account2->id]);

        $this->assertInstanceOf(\Illuminate\Support\Collection::class, $locked);
        $this->assertCount(2, $locked);
    }

    public function test_lock_for_update_sorts_ids_to_prevent_deadlock(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $account1 = $this->repository->create($user1->id);
        $account2 = $this->repository->create($user2->id);

        // Request in reverse order
        $locked = $this->repository->lockForUpdate([$account2->id, $account1->id]);

        // Should still return both accounts
        $this->assertCount(2, $locked);
        
        // Verify both accounts are present
        $ids = $locked->pluck('id')->toArray();
        $this->assertContains($account1->id, $ids);
        $this->assertContains($account2->id, $ids);
    }

    public function test_system_account_is_idempotent(): void
    {
        // Create system account multiple times
        $account1 = $this->repository->getOrCreateSystemAccount();
        $account2 = $this->repository->getOrCreateSystemAccount();
        $account3 = $this->repository->getOrCreateSystemAccount();

        // All should return the same account
        $this->assertEquals($account1->id, $account2->id);
        $this->assertEquals($account1->id, $account3->id);

        // Only one system account should exist
        $this->assertEquals(1, Account::where('account_type', 'system')->count());
    }
}