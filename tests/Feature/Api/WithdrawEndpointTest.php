<?php

use App\Models\Transaction;

describe('POST /api/withdraw', function () {

    // --- Happy path ---

    it('returns 201 with correct JSON structure', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '3.00000000',
            'idempotency_key' => 'wd-api-1',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'transaction' => ['id', 'wallet_id', 'type', 'amount', 'status', 'idempotency_key'],
                'wallet_balance',
            ]);
    });

    it('persists the withdrawal in the database', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '4.00000000',
            'idempotency_key' => 'wd-api-2',
        ]);

        expect($wallet->refresh()->balance)->toBe('6.00000000');
        expect(Transaction::where('idempotency_key', 'wd-api-2')->exists())->toBeTrue();
    });

    it('correctly deducts balance after withdrawal', function () {
        $wallet = createUserWithWallet('BTC', '20.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '8.00000000',
            'idempotency_key' => 'wd-api-3',
        ]);

        $response->assertCreated()
            ->assertJsonPath('wallet_balance', '12.00000000');
    });

    // --- Insufficient balance ---

    it('returns 422 when amount exceeds balance', function () {
        $wallet = createUserWithWallet('BTC', '5.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '10.00000000',
            'idempotency_key' => 'wd-api-insuf-1',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error', fn ($v) => str_contains($v, 'Insufficient balance'));
    });

    it('does not create a transaction when balance is insufficient', function () {
        $wallet = createUserWithWallet('BTC', '5.00000000');

        $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '10.00000000',
            'idempotency_key' => 'wd-api-insuf-2',
        ]);

        expect(Transaction::where('idempotency_key', 'wd-api-insuf-2')->exists())->toBeFalse();
    });

    it('considers locked_balance when checking available balance', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000', '7.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '5.00000000',
            'idempotency_key' => 'wd-api-locked',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error', fn ($v) => str_contains($v, 'Insufficient balance'));
    });

    // --- Idempotency ---

    it('returns the same transaction on duplicate request', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');
        $payload = [
            'wallet_id' => $wallet->id,
            'amount' => '3.00000000',
            'idempotency_key' => 'wd-api-idem',
        ];

        $r1 = $this->postJson('/api/withdraw', $payload);
        $r2 = $this->postJson('/api/withdraw', $payload);

        expect($r2->json('transaction.id'))->toBe($r1->json('transaction.id'));
        expect($wallet->refresh()->balance)->toBe('7.00000000');
    });

    // --- Validation ---

    it('returns 422 when wallet_id is missing', function () {
        $response = $this->postJson('/api/withdraw', [
            'amount' => '1.00000000',
            'idempotency_key' => 'wd-val-1',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('wallet_id');
    });

    it('returns 422 when amount is zero', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '0',
            'idempotency_key' => 'wd-val-2',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when amount is negative', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '-1.00000000',
            'idempotency_key' => 'wd-val-3',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when amount has more than 8 decimals', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '1.000000001',
            'idempotency_key' => 'wd-val-4',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when idempotency_key is missing', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => $wallet->id,
            'amount' => '1.00000000',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    });

    it('returns 422 when wallet_id does not exist', function () {
        $response = $this->postJson('/api/withdraw', [
            'wallet_id' => 99999,
            'amount' => '1.00000000',
            'idempotency_key' => 'wd-val-6',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('wallet_id');
    });
});
