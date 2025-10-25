<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Account>
 */
class AccountFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'account_type' => 'user',
            'status' => 'active',
        ];
    }

    /**
     * Set account balance in centavos.
     *
     * @param int $centavos
     * @return static
     */
    public function withBalance(int $centavos): static
    {
        return $this->state(function (array $attributes) use ($centavos) {
            return ['balance' => $centavos];
        });
    }

    /**
     * Set account balance in reais (BRL).
     *
     * @param float $reais
     * @return static
     */
    public function withBalanceInReais(float $reais): static
    {
        return $this->withBalance((int) ($reais * 100));
    }
}