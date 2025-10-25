<?php

namespace Tests\Unit\Services;

use App\Models\Account;
use App\Models\User;
use App\Repositories\AccountRepositoryInterface;
use App\Repositories\UserRepositoryInterface;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class UserServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserService $service;
    private UserRepositoryInterface $userRepository;
    private AccountRepositoryInterface $accountRepository;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->userRepository = app(UserRepositoryInterface::class);
        $this->accountRepository = app(AccountRepositoryInterface::class);
        $this->service = new UserService($this->userRepository, $this->accountRepository);
    }

    public function test_create_user_with_account(): void
    {
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
        ];

        $user = $this->service->createUserWithAccount($userData);

        $this->assertInstanceOf(User::class, $user);
        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        
        // Verify account was created
        $this->assertNotNull($user->account);
        $this->assertInstanceOf(Account::class, $user->account);
        $this->assertEquals(0, $user->account->balance);
    }

    public function test_account_is_created_with_default_balance(): void
    {
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
        ];

        $user = $this->service->createUserWithAccount($userData);

        $this->assertEquals(0, $user->account->balance);
        $this->assertEquals(0.0, $user->account->balance_in_reais);
        $this->assertEquals('R$ 0,00', $user->account->formatted_balance);
    }

    public function test_transaction_rolls_back_on_user_creation_failure(): void
    {
        $userRepository = Mockery::mock(UserRepositoryInterface::class);
        $accountRepository = Mockery::mock(AccountRepositoryInterface::class);
        
        $userRepository->shouldReceive('create')
            ->once()
            ->andThrow(new \Exception('User creation failed'));
        
        $accountRepository->shouldNotReceive('create');
        
        $service = new UserService($userRepository, $accountRepository);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('User creation failed');

        $service->createUserWithAccount([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);
        
        // Verify user was not persisted (transaction rolled back)
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_transaction_rolls_back_on_account_creation_failure(): void
    {
        $userRepository = Mockery::mock(UserRepositoryInterface::class);
        $accountRepository = Mockery::mock(AccountRepositoryInterface::class);
        
        $mockUser = Mockery::mock(User::class)->makePartial();
        $mockUser->shouldReceive('getAttribute')->with('id')->andReturn(1);
        $mockUser->shouldReceive('load')->with('account')->andReturnSelf();
        $mockUser->shouldReceive('setAttribute')->andReturnSelf();
        
        $userRepository->shouldReceive('create')
            ->once()
            ->andReturn($mockUser);
        
        $accountRepository->shouldReceive('create')
            ->once()
            ->with(1)
            ->andThrow(new \Exception('Account creation failed'));
        
        $service = new UserService($userRepository, $accountRepository);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Account creation failed');

        $service->createUserWithAccount([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        // Verify user was not persisted (transaction rolled back)
        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_both_user_and_account_are_persisted(): void
    {
        $userData = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
        ];

        $user = $this->service->createUserWithAccount($userData);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'test@example.com',
        ]);

        $this->assertDatabaseHas('accounts', [
            'user_id' => $user->id,
            'balance' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}