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

    public function test_create_account_for_user(): void
    {
        $user = User::factory()->create();

        $account = $this->repository->create($user->id);

        $this->assertInstanceOf(Account::class, $account);
        $this->assertEquals($user->id, $account->user_id);
        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->id,
        ]);
    }

    public function test_created_account_has_default_balance_zero(): void
    {
        $user = User::factory()->create();

        $account = $this->repository->create($user->id);

        $this->assertEquals(0, $account->balance);
        $this->assertEquals(0.0, $account->balance_in_reais);
    }

    public function test_account_is_persisted_to_database(): void
    {
        $user = User::factory()->create();

        $account = $this->repository->create($user->id);

        $this->assertTrue($account->exists);
        $this->assertNotNull($account->id);
        $this->assertNotNull($account->created_at);
        $this->assertNotNull($account->updated_at);
    }

    public function test_account_belongs_to_user(): void
    {
        $user = User::factory()->create();

        $account = $this->repository->create($user->id);

        $this->assertEquals($user->id, $account->user->id);
        $this->assertEquals($user->email, $account->user->email);
    }
}