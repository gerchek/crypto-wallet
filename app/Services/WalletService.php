<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

class WalletService
{
    /**
     * Deposit funds into a wallet.
     *
     * Uses idempotency key to prevent duplicate deposits.
     * Wraps the operation in a DB transaction for atomicity.
     */
    public function deposit(Wallet $wallet, string $amount, string $idempotencyKey, ?string $txHash = null): Transaction
    {
        return DB::transaction(function () use ($wallet, $amount, $idempotencyKey, $txHash) {
            // Idempotency: return existing transaction if already processed
            $existing = Transaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            // Lock the wallet row to prevent race conditions
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            $transaction = Transaction::create([
                'wallet_id' => $wallet->id,
                'type' => TransactionType::Deposit,
                'amount' => $amount,
                'status' => TransactionStatus::Confirmed,
                'tx_hash' => $txHash,
                'idempotency_key' => $idempotencyKey,
            ]);

            $wallet->update([
                'balance' => bcadd($wallet->balance, $amount, 8),
            ]);

            return $transaction;
        });
    }

    /**
     * Withdraw funds from a wallet.
     *
     * Flow:
     * 1. Lock the wallet row (SELECT FOR UPDATE) to prevent race conditions
     * 2. Check available balance (balance - locked_balance)
     * 3. Lock the funds (increase locked_balance)
     * 4. Create a pending transaction
     * 5. Confirm the withdrawal: deduct from balance and locked_balance
     *
     * Uses idempotency key to prevent double spending.
     */
    public function withdraw(Wallet $wallet, string $amount, string $idempotencyKey): Transaction
    {
        return DB::transaction(function () use ($wallet, $amount, $idempotencyKey) {
            // Idempotency: return existing transaction if already processed
            $existing = Transaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            // Lock the wallet row to prevent concurrent modifications
            $wallet = Wallet::lockForUpdate()->find($wallet->id);

            $availableBalance = bcsub($wallet->balance, $wallet->locked_balance, 8);

            if (bccomp($availableBalance, $amount, 8) < 0) {
                throw new InsufficientBalanceException(
                    "Insufficient balance. Available: {$availableBalance}, requested: {$amount}"
                );
            }

            // Lock the funds first
            $wallet->update([
                'locked_balance' => bcadd($wallet->locked_balance, $amount, 8),
            ]);

            // Create pending transaction
            $transaction = Transaction::create([
                'wallet_id' => $wallet->id,
                'type' => TransactionType::Withdraw,
                'amount' => $amount,
                'status' => TransactionStatus::Pending,
                'idempotency_key' => $idempotencyKey,
            ]);

            // Confirm the withdrawal: deduct from both balance and locked_balance
            $wallet->update([
                'balance' => bcsub($wallet->balance, $amount, 8),
                'locked_balance' => bcsub($wallet->locked_balance, $amount, 8),
            ]);

            $transaction->update(['status' => TransactionStatus::Confirmed]);

            return $transaction->refresh();
        });
    }
}
