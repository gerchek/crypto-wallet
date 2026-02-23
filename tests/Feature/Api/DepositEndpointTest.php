<?php

use App\Models\Transaction;

describe('POST /api/deposit', function () {

    // --- Happy path ---

    it('returns 201 with correct JSON structure', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '5.00000000',
            'idempotency_key' => 'dep-api-1',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'transaction' => ['id', 'wallet_id', 'type', 'amount', 'status', 'idempotency_key'],
                'wallet_balance',
            ]);
    });

    it('persists the deposit in the database', function () {
        $wallet = createUserWithWallet();

        $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '7.00000000',
            'idempotency_key' => 'dep-api-2',
        ]);

        expect($wallet->refresh()->balance)->toBe('7.00000000');
        expect(Transaction::where('idempotency_key', 'dep-api-2')->exists())->toBeTrue();
    });

    it('stores tx_hash when provided', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '1.00000000',
            'idempotency_key' => 'dep-api-3',
            'tx_hash' => 'hash-xyz',
        ]);

        $response->assertCreated()
            ->assertJsonPath('transaction.tx_hash', 'hash-xyz');
    });

    // --- Idempotency ---

    it('returns the same transaction on duplicate request', function () {
        $wallet = createUserWithWallet();
        $payload = [
            'wallet_id' => $wallet->id,
            'amount' => '5.00000000',
            'idempotency_key' => 'dep-api-idem',
        ];

        $r1 = $this->postJson('/api/deposit', $payload);
        $r2 = $this->postJson('/api/deposit', $payload);

        expect($r2->json('transaction.id'))->toBe($r1->json('transaction.id'));
        expect($wallet->refresh()->balance)->toBe('5.00000000');
    });

    // --- Precision ---

    it('handles 8 decimal places via API', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '0.00000001',
            'idempotency_key' => 'dep-api-prec',
        ]);

        $response->assertCreated();
        expect($wallet->refresh()->balance)->toBe('0.00000001');
    });

    // --- Validation ---

    it('returns 422 when wallet_id is missing', function () {
        $response = $this->postJson('/api/deposit', [
            'amount' => '1.00000000',
            'idempotency_key' => 'dep-val-1',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('wallet_id');
    });

    it('returns 422 when wallet_id does not exist', function () {
        $response = $this->postJson('/api/deposit', [
            'wallet_id' => 99999,
            'amount' => '1.00000000',
            'idempotency_key' => 'dep-val-2',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('wallet_id');
    });

    it('returns 422 when amount is missing', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'idempotency_key' => 'dep-val-3',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when amount is zero', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '0',
            'idempotency_key' => 'dep-val-4',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when amount is negative', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '-5.00000000',
            'idempotency_key' => 'dep-val-5',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when amount has more than 8 decimals', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '1.000000001',
            'idempotency_key' => 'dep-val-6',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    });

    it('returns 422 when idempotency_key is missing', function () {
        $wallet = createUserWithWallet();

        $response = $this->postJson('/api/deposit', [
            'wallet_id' => $wallet->id,
            'amount' => '1.00000000',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    });
});
