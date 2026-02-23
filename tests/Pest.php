<?php

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(Tests\TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit', 'Feature');

/**
 * Create a user with a wallet for testing.
 */
function createUserWithWallet(string $currency = 'BTC', string $balance = '0.00000000', string $lockedBalance = '0.00000000'): Wallet
{
    $user = User::factory()->create();

    return Wallet::factory()
        ->for($user)
        ->create([
            'currency' => $currency,
            'balance' => $balance,
            'locked_balance' => $lockedBalance,
        ]);
}
