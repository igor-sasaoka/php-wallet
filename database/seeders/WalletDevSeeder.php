<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\User;
use App\Services\LedgerServiceInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class WalletDevSeeder extends Seeder
{
    /**
     * Track transaction statistics for summary.
     */
    protected array $stats = [
        'total_deposits' => 0,
        'total_transfers' => 0,
        'deposit_amount' => 0,
        'transfer_amount' => 0,
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('🏗️  Populating Development Wallet Database');
        $this->command->line(str_repeat('─', 60));

        // Ensure system account exists first
        $this->ensureSystemAccount();

        // Create all users with accounts
        $users = $this->createUsers();

        // Create deposits for all users
        $this->createDeposits($users);

        // Create transfer network
        $this->createTransferNetwork($users);

        // Display final summary
        $this->displaySummary($users);

        $this->command->info('✅ Development wallet population completed successfully!');
    }

    /**
     * Ensure system account exists.
     */
    protected function ensureSystemAccount(): void
    {
        $systemAccount = Account::where('account_type', 'system')
            ->where('account_number', 'SYSTEM_000000')
            ->first();

        if (!$systemAccount) {
            Account::create([
                'user_id' => null,
                'account_number' => 'SYSTEM_000000',
                'account_type' => 'system',
                'status' => 'active',
                'balance' => 0,
            ]);
            $this->command->line('✓ System account created');
        }
    }

    /**
     * Create all test users with accounts.
     */
    protected function createUsers(): array
    {
        $this->command->line('👥 Creating users and accounts...');

        $usersData = [
            [
                'email' => 'test@mail.com',
                'name' => 'Test User',
                'password' => Hash::make('Senha@123'),
            ],
            [
                'email' => 'maria@example.com',
                'name' => 'Maria Silva',
                'password' => Hash::make('Senha@123'),
            ],
            [
                'email' => 'joao@example.com',
                'name' => 'João Santos',
                'password' => Hash::make('Senha@123'),
            ],
            [
                'email' => 'pedro@example.com',
                'name' => 'Pedro Costa',
                'password' => Hash::make('Senha@123'),
            ],
            [
                'email' => 'ana@example.com',
                'name' => 'Ana Oliveira',
                'password' => Hash::make('Senha@123'),
            ],
        ];

        $users = [];
        foreach ($usersData as $userData) {
            // Use firstOrCreate to avoid duplicates
            $user = User::firstOrCreate(
                ['email' => $userData['email']],
                array_merge($userData, ['email_verified_at' => now()])
            );
            // Log the user creation attempt
            $this->command->line("Attempting to create user: {$userData['name']} ({$userData['email']})");

            // Check if account already exists before creating
            $account = Account::where('user_id', $user->id)->first();
            if (!$account) {
                try {
                    $account = Account::create([
                        'user_id' => $user->id,
                        'account_type' => 'user',
                        'status' => 'active',
                    ]);
                } catch (\Exception $e) {
                    // Log the error message for debugging
                    $this->command->error("Error creating account for {$user->name}: {$e->getMessage()}");
                    // Account might have been created by another process or already exists
                    // Force reload from database
                    $account = Account::where('user_id', $user->id)->first();
                    
                    if (!$account) {
                        // If still null, something is wrong - skip this user
                        $this->command->error("  ✗ Failed to create/find account for {$user->name}");
                        // If account creation/finding fails, do not add user to the $users array
                        continue;
                    }
                }
            }

            // Set the account relationship manually
            $user->setRelation('account', $account);
            // Only add user to the $users array if account was successfully created/found
            $users[$userData['email']] = $user;

            $this->command->line("  ✓ {$user->name} ({$user->email}) - Account: {$account->account_number}");
        }

        $this->command->line('');
        return $users;
    }

    /**
     * Create deposits for all users.
     */
    protected function createDeposits(array $users): void
    {
        $this->command->line('💰 Creating deposits...');

        $ledgerService = app(LedgerServiceInterface::class);

        $deposits = [
            // Test user deposits
            'test@mail.com' => [
                ['amount' => 500000, 'description' => 'Salary Deposit - October'],
                ['amount' => 250000, 'description' => 'Freelance Project Payment'],
                ['amount' => 100000, 'description' => 'Bonus Payment'],
                ['amount' => 75000, 'description' => 'Investment Returns'],
                ['amount' => 50000, 'description' => 'Gift from Family'],
            ],
            // Maria deposits
            'maria@example.com' => [
                ['amount' => 400000, 'description' => 'Monthly Salary'],
                ['amount' => 150000, 'description' => 'Consulting Fee'],
                ['amount' => 80000, 'description' => 'Side Project'],
            ],
            // João deposits
            'joao@example.com' => [
                ['amount' => 350000, 'description' => 'Salary Payment'],
                ['amount' => 120000, 'description' => 'Bonus'],
                ['amount' => 60000, 'description' => 'Freelance Work'],
            ],
            // Pedro deposits
            'pedro@example.com' => [
                ['amount' => 300000, 'description' => 'Monthly Income'],
                ['amount' => 100000, 'description' => 'Extra Work'],
            ],
            // Ana deposits
            'ana@example.com' => [
                ['amount' => 280000, 'description' => 'Salary'],
                ['amount' => 90000, 'description' => 'Commission'],
            ],
        ];

        foreach ($deposits as $email => $userDeposits) {
            // Check if user exists in the $users array before proceeding
            if (!isset($users[$email])) {
                $this->command->error("  ✗ Skipping deposits for {$email} - User not found");
                continue;
            }
            
            $user = $users[$email];

            foreach ($userDeposits as $deposit) {
                try {
                    $ledgerService->createDeposit(
                        $user->account->id,
                        $deposit['amount'],
                        ['description' => $deposit['description']]
                    );

                    $this->stats['total_deposits']++;
                    $this->stats['deposit_amount'] += $deposit['amount'];

                    $this->command->line(
                        "  ✓ {$user->name}: R$ " .
                        number_format($deposit['amount'] / 100, 2, ',', '.') .
                        " - {$deposit['description']}"
                    );
                } catch (\Exception $e) {
                    $this->command->error("  ✗ Failed deposit for {$user->name}: {$e->getMessage()}");
                }
            }
        }

        $this->command->line('');
    }

    /**
     * Create transfer network between users.
     */
    protected function createTransferNetwork(array $users): void
    {
        $this->command->line('🔄 Creating transfer network...');

        $ledgerService = app(LedgerServiceInterface::class);

        $transfers = [
            // Test user sends to others
            [
                'from' => 'test@mail.com',
                'to' => 'maria@example.com',
                'amount' => 50000,
                'description' => 'Rent Payment',
            ],
            [
                'from' => 'test@mail.com',
                'to' => 'joao@example.com',
                'amount' => 20000,
                'description' => 'Utility Bills',
            ],
            [
                'from' => 'test@mail.com',
                'to' => 'joao@example.com',
                'amount' => 15000,
                'description' => 'Dinner Payment',
            ],
            // Maria sends to João
            [
                'from' => 'maria@example.com',
                'to' => 'joao@example.com',
                'amount' => 30000,
                'description' => 'Shared Expenses',
            ],
            // João sends to Ana
            [
                'from' => 'joao@example.com',
                'to' => 'ana@example.com',
                'amount' => 25000,
                'description' => 'Birthday Gift',
            ],
            // Pedro sends to test user
            [
                'from' => 'pedro@example.com',
                'to' => 'test@mail.com',
                'amount' => 40000,
                'description' => 'Debt Repayment',
            ],
            // Ana sends to test user
            [
                'from' => 'ana@example.com',
                'to' => 'test@mail.com',
                'amount' => 35000,
                'description' => 'Gift',
            ],
            // Additional cross-transfers for variety
            [
                'from' => 'maria@example.com',
                'to' => 'pedro@example.com',
                'amount' => 20000,
                'description' => 'Loan Repayment',
            ],
            [
                'from' => 'pedro@example.com',
                'to' => 'ana@example.com',
                'amount' => 15000,
                'description' => 'Service Payment',
            ],
        ];

        foreach ($transfers as $transfer) {
            // Check if both users exist in the $users array before proceeding
            if (!isset($users[$transfer['from']]) || !isset($users[$transfer['to']])) {
                $this->command->error("  ✗ Skipping transfer from {$transfer['from']} to {$transfer['to']} - User(s) not found");
                continue;
            }
            
            $fromUser = $users[$transfer['from']];
            $toUser = $users[$transfer['to']];

            try {
                $ledgerService->createTransfer(
                    $fromUser->account->id,
                    $toUser->account->id,
                    $transfer['amount'],
                    [
                        'description' => $transfer['description'],
                        'recipient_account' => $toUser->account->account_number,
                    ]
                );

                $this->stats['total_transfers']++;
                $this->stats['transfer_amount'] += $transfer['amount'];

                $this->command->line(
                    "  ✓ {$fromUser->name} → {$toUser->name}: R$ " .
                    number_format($transfer['amount'] / 100, 2, ',', '.') .
                    " - {$transfer['description']}"
                );
            } catch (\Exception $e) {
                $this->command->error(
                    "  ✗ Failed transfer {$fromUser->name} → {$toUser->name}: {$e->getMessage()}"
                );
            }
        }

        $this->command->line('');
    }

    /**
     * Display final summary with all user balances.
     */
    protected function displaySummary(array $users): void
    {
        $this->command->line('📊 Summary:');
        $this->command->line(str_repeat('─', 60));

        $totalTransactions = $this->stats['total_deposits'] + $this->stats['total_transfers'];

        $this->command->line("Total Transactions: {$totalTransactions}");
        $this->command->line("  • Deposits: {$this->stats['total_deposits']} (R$ " .
            number_format($this->stats['deposit_amount'] / 100, 2, ',', '.') . ")");
        $this->command->line("  • Transfers: {$this->stats['total_transfers']} (R$ " .
            number_format($this->stats['transfer_amount'] / 100, 2, ',', '.') . ")");

        $this->command->line('');
        $this->command->line('User Balances:');

        foreach ($users as $email => $user) {
            $user->account->refresh();
            $this->command->line(
                "  • {$user->name}: {$user->account->formatted_balance} " .
                "({$user->account->account_number})"
            );
        }

        $this->command->line('');
    }
}