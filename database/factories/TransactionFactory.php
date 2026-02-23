<?php

namespace Database\Factories;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    protected $model = Transaction::class;

    public function definition(): array
    {
        return [
            'wallet_id' => Wallet::factory(),
            'type' => TransactionType::Deposit,
            'amount' => '1.00000000',
            'status' => TransactionStatus::Confirmed,
            'tx_hash' => null,
            'idempotency_key' => Str::uuid()->toString(),
        ];
    }

    public function deposit(): static
    {
        return $this->state(fn () => [
            'type' => TransactionType::Deposit,
            'status' => TransactionStatus::Confirmed,
        ]);
    }

    public function withdrawal(): static
    {
        return $this->state(fn () => [
            'type' => TransactionType::Withdraw,
            'status' => TransactionStatus::Confirmed,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => TransactionStatus::Pending,
        ]);
    }
}
