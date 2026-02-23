<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'currency' => 'BTC',
            'balance' => '0.00000000',
            'locked_balance' => '0.00000000',
        ];
    }

    public function withBalance(string $balance): static
    {
        return $this->state(fn () => [
            'balance' => $balance,
        ]);
    }

    public function withLockedBalance(string $lockedBalance): static
    {
        return $this->state(fn () => [
            'locked_balance' => $lockedBalance,
        ]);
    }
}
