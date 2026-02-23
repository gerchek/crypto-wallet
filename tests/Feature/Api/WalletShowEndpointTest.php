<?php

use App\Models\User;
use App\Models\Wallet;

describe('GET /api/wallet', function () {

    it('returns wallet data for a valid user', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->getJson("/api/wallet?user_id={$wallet->user_id}");

        $response->assertOk()
            ->assertJsonPath('wallets.0.id', $wallet->id)
            ->assertJsonPath('wallets.0.currency', 'BTC')
            ->assertJsonPath('wallets.0.balance', '10.00000000');
    });

    it('returns multiple wallets for a user', function () {
        $user = User::factory()->create();
        Wallet::factory()->for($user)->create(['currency' => 'BTC', 'balance' => '1.00000000']);
        Wallet::factory()->for($user)->create(['currency' => 'ETH', 'balance' => '2.00000000']);

        $response = $this->getJson("/api/wallet?user_id={$user->id}");

        $response->assertOk()
            ->assertJsonCount(2, 'wallets');
    });

    it('returns correct available_balance', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000', '3.00000000');

        $response = $this->getJson("/api/wallet?user_id={$wallet->user_id}");

        $response->assertOk()
            ->assertJsonPath('wallets.0.available_balance', '7.00000000');
    });

    it('returns empty array when user has no wallets', function () {
        $user = User::factory()->create();

        $response = $this->getJson("/api/wallet?user_id={$user->id}");

        $response->assertOk()
            ->assertJsonPath('wallets', []);
    });

    // --- Validation ---

    it('returns 422 when user_id is missing', function () {
        $response = $this->getJson('/api/wallet');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    });

    it('returns 422 when user_id is not an integer', function () {
        $response = $this->getJson('/api/wallet?user_id=abc');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    });

    it('returns 422 when user_id does not exist', function () {
        $response = $this->getJson('/api/wallet?user_id=99999');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    });
});
