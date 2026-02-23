<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\WithdrawRequest;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService,
    ) {}

    /**
     * GET /api/wallet?user_id=1
     */
    public function show(Request $request): JsonResponse
    {
        $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $wallets = Wallet::where('user_id', $request->user_id)
            ->get()
            ->map(fn (Wallet $w) => [
                'id' => $w->id,
                'currency' => $w->currency,
                'balance' => $w->balance,
                'locked_balance' => $w->locked_balance,
                'available_balance' => $w->available_balance,
            ]);

        return response()->json(['wallets' => $wallets]);
    }

    /**
     * POST /api/deposit
     */
    public function deposit(DepositRequest $request): JsonResponse
    {
        $wallet = Wallet::findOrFail($request->wallet_id);

        $transaction = $this->walletService->deposit(
            wallet: $wallet,
            amount: $request->amount,
            idempotencyKey: $request->idempotency_key,
            txHash: $request->tx_hash,
        );

        return response()->json([
            'transaction' => $transaction,
            'wallet_balance' => $wallet->refresh()->balance,
        ], 201);
    }

    /**
     * POST /api/withdraw
     */
    public function withdraw(WithdrawRequest $request): JsonResponse
    {
        $wallet = Wallet::findOrFail($request->wallet_id);

        try {
            $transaction = $this->walletService->withdraw(
                wallet: $wallet,
                amount: $request->amount,
                idempotencyKey: $request->idempotency_key,
            );
        } catch (InsufficientBalanceException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'transaction' => $transaction,
            'wallet_balance' => $wallet->refresh()->balance,
        ], 201);
    }
}
