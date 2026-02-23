<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Transaction;
use App\Services\WalletService;

describe('WalletService::withdraw', function () {
    beforeEach(function () {
        $this->service = app(WalletService::class);
    });

    // --- Happy path ---

    it('creates a confirmed withdrawal transaction', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $tx = $this->service->withdraw($wallet, '3.00000000', 'wd-1');

        expect($tx)
            ->toBeInstanceOf(Transaction::class)
            ->type->toBe(TransactionType::Withdraw)
            ->status->toBe(TransactionStatus::Confirmed)
            ->amount->toBe('3.00000000');
    });

    it('deducts from wallet balance after withdrawal', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->service->withdraw($wallet, '4.00000000', 'wd-2');

        expect($wallet->refresh()->balance)->toBe('6.00000000');
    });

    it('resets locked_balance to zero after confirmed withdrawal', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->service->withdraw($wallet, '5.00000000', 'wd-3');

        expect($wallet->refresh()->locked_balance)->toBe('0.00000000');
    });

    it('handles sequential withdrawals correctly', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->service->withdraw($wallet, '3.00000000', 'wd-4a');
        $this->service->withdraw($wallet, '2.00000000', 'wd-4b');

        expect($wallet->refresh()->balance)->toBe('5.00000000');
    });

    it('allows withdrawing the entire balance', function () {
        $wallet = createUserWithWallet('BTC', '7.50000000');

        $this->service->withdraw($wallet, '7.50000000', 'wd-5');

        expect($wallet->refresh()->balance)->toBe('0.00000000');
    });

    // --- Precision ---

    it('handles 8 decimal places correctly', function () {
        $wallet = createUserWithWallet('BTC', '1.00000000');

        $this->service->withdraw($wallet, '0.00000001', 'wd-6');

        expect($wallet->refresh()->balance)->toBe('0.99999999');
    });

    it('handles large amounts correctly', function () {
        $wallet = createUserWithWallet('BTC', '99999999999.12345678');

        $this->service->withdraw($wallet, '99999999999.12345678', 'wd-6-large');

        expect($wallet->refresh()->balance)->toBe('0.00000000');
    });

    // --- Insufficient balance ---

    it('throws exception when balance is zero', function () {
        $wallet = createUserWithWallet('BTC', '0.00000000');

        expect(fn () => $this->service->withdraw($wallet, '1.00000000', 'wd-7'))
            ->toThrow(InsufficientBalanceException::class);
    });

    it('throws exception when amount exceeds balance', function () {
        $wallet = createUserWithWallet('BTC', '5.00000000');

        expect(fn () => $this->service->withdraw($wallet, '10.00000000', 'wd-8'))
            ->toThrow(InsufficientBalanceException::class);
    });

    it('throws exception when locked_balance reduces available balance', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000', '6.00000000');

        expect(fn () => $this->service->withdraw($wallet, '5.00000000', 'wd-9'))
            ->toThrow(InsufficientBalanceException::class);
    });

    it('does not change balance when withdrawal fails', function () {
        $wallet = createUserWithWallet('BTC', '5.00000000');

        try {
            $this->service->withdraw($wallet, '10.00000000', 'wd-10');
        } catch (InsufficientBalanceException) {
        }

        expect($wallet->refresh()->balance)->toBe('5.00000000');
    });

    // --- Idempotency ---

    it('returns the same transaction for duplicate idempotency key', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $tx1 = $this->service->withdraw($wallet, '3.00000000', 'wd-idem-1');
        $tx2 = $this->service->withdraw($wallet, '3.00000000', 'wd-idem-1');

        expect($tx2->id)->toBe($tx1->id);
    });

    it('does not double-deduct balance on duplicate withdrawal', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->service->withdraw($wallet, '3.00000000', 'wd-idem-2');
        $this->service->withdraw($wallet, '3.00000000', 'wd-idem-2');

        expect($wallet->refresh()->balance)->toBe('7.00000000');
    });

    it('creates only one transaction record for duplicate idempotency key', function () {
        $wallet = createUserWithWallet('BTC', '10.00000000');

        $this->service->withdraw($wallet, '3.00000000', 'wd-idem-3');
        $this->service->withdraw($wallet, '3.00000000', 'wd-idem-3');

        expect(Transaction::where('idempotency_key', 'wd-idem-3')->count())->toBe(1);
    });
});
