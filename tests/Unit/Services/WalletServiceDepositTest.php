<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Services\WalletService;

describe('WalletService::deposit', function () {
    beforeEach(function () {
        $this->service = app(WalletService::class);
    });

    // --- Happy path ---

    it('creates a confirmed deposit transaction', function () {
        $wallet = createUserWithWallet();

        $tx = $this->service->deposit($wallet, '1.00000000', 'dep-1');

        expect($tx)
            ->toBeInstanceOf(Transaction::class)
            ->type->toBe(TransactionType::Deposit)
            ->status->toBe(TransactionStatus::Confirmed)
            ->amount->toBe('1.00000000');
    });

    it('increases wallet balance after deposit', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '5.50000000', 'dep-2');

        expect($wallet->refresh()->balance)->toBe('5.50000000');
    });

    it('accumulates balance across multiple deposits', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '2.00000000', 'dep-3a');
        $this->service->deposit($wallet, '3.00000000', 'dep-3b');

        expect($wallet->refresh()->balance)->toBe('5.00000000');
    });

    it('stores tx_hash when provided', function () {
        $wallet = createUserWithWallet();

        $tx = $this->service->deposit($wallet, '1.00000000', 'dep-4', 'abc123hash');

        expect($tx->tx_hash)->toBe('abc123hash');
    });

    // --- Precision ---

    it('handles 8 decimal places correctly', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '0.00000001', 'dep-5');

        expect($wallet->refresh()->balance)->toBe('0.00000001');
    });

    it('handles large amounts correctly', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '99999999999.12345678', 'dep-6');

        expect($wallet->refresh()->balance)->toBe('99999999999.12345678');
    });

    // --- Idempotency ---

    it('returns the same transaction for duplicate idempotency key', function () {
        $wallet = createUserWithWallet();

        $tx1 = $this->service->deposit($wallet, '1.00000000', 'dep-idem-1');
        $tx2 = $this->service->deposit($wallet, '1.00000000', 'dep-idem-1');

        expect($tx2->id)->toBe($tx1->id);
    });

    it('does not double-credit balance on duplicate deposit', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '5.00000000', 'dep-idem-2');
        $this->service->deposit($wallet, '5.00000000', 'dep-idem-2');

        expect($wallet->refresh()->balance)->toBe('5.00000000');
    });

    it('creates only one transaction record for duplicate idempotency key', function () {
        $wallet = createUserWithWallet();

        $this->service->deposit($wallet, '1.00000000', 'dep-idem-3');
        $this->service->deposit($wallet, '1.00000000', 'dep-idem-3');

        expect(Transaction::where('idempotency_key', 'dep-idem-3')->count())->toBe(1);
    });

    // --- locked_balance ---

    it('does not change locked_balance on deposit', function () {
        $wallet = createUserWithWallet('BTC', '0.00000000', '0.00000000');

        $this->service->deposit($wallet, '10.00000000', 'dep-lock-1');

        expect($wallet->refresh()->locked_balance)->toBe('0.00000000');
    });

    it('does not change existing locked_balance on deposit', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000', '3.00000000');

        $this->service->deposit($wallet, '5.00000000', 'dep-lock-2');

        expect($wallet->refresh()->locked_balance)->toBe('3.00000000');
    });
});
