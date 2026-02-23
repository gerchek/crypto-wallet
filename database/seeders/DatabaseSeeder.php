<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::create(['email' => 'user@example.com']);

        Wallet::create([
            'user_id' => $user->id,
            'currency' => 'BTC',
            'balance' => 0,
            'locked_balance' => 0,
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'currency' => 'ETH',
            'balance' => 0,
            'locked_balance' => 0,
        ]);
    }
}
