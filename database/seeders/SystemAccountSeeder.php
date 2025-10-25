<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

class SystemAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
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

            $this->command->info('Conta do sistema criada com sucesso.');
        } else {
            $this->command->info('Conta do sistema já existe.');
        }
    }
}
