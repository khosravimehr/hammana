<?php

namespace App\Modules\Wallet\Services;

use App\Models\User;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Exceptions\InsufficientFunds;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Rial wallet ledger (kept fully separate from introduction credits).
 * Every change is an immutable row with a unique idempotency key; the wallet row is
 * locked for each write and its balance is the running total of the ledger.
 */
class WalletLedger
{
    public function wallet(int $userId): Wallet
    {
        DB::table('wallets')->insertOrIgnore(['user_id' => $userId, 'balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Wallet::where('user_id', $userId)->firstOrFail();
    }

    public function balance(int $userId): int
    {
        return (int) (Wallet::where('user_id', $userId)->value('balance') ?? 0);
    }

    /** Must be called inside a transaction. */
    public function lock(int $userId): Wallet
    {
        // Lock first, create only when missing: INSERT IGNORE on an existing row takes a shared
        // lock, and upgrading it to FOR UPDATE deadlocked concurrent spenders (tests/Concurrency).
        if ($wallet = Wallet::where('user_id', $userId)->lockForUpdate()->first()) {
            return $wallet;
        }
        $this->wallet($userId);

        return Wallet::where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    public function credit(int $userId, int $amount, WalletTxType $type, string $key, ?string $refType = null, ?int $refId = null, ?User $actor = null, ?string $note = null): WalletTransaction
    {
        return $this->write($userId, abs($amount), $type, $key, $refType, $refId, $actor, $note);
    }

    /** @throws InsufficientFunds */
    public function debit(int $userId, int $amount, WalletTxType $type, string $key, ?string $refType = null, ?int $refId = null, ?User $actor = null, ?string $note = null): WalletTransaction
    {
        return $this->write($userId, -abs($amount), $type, $key, $refType, $refId, $actor, $note);
    }

    private function write(int $userId, int $amount, WalletTxType $type, string $key, ?string $refType, ?int $refId, ?User $actor, ?string $note): WalletTransaction
    {
        if ($amount === 0) {
            throw new InvalidArgumentException('Amount must not be zero.');
        }

        return DB::transaction(function () use ($userId, $amount, $type, $key, $refType, $refId, $actor, $note) {
            $wallet = $this->lock($userId);

            if ($existing = WalletTransaction::where('idempotency_key', $key)->first()) {
                return $existing;
            }

            $balance = $wallet->balance + $amount;
            if ($balance < 0) {
                throw new InsufficientFunds(-$balance);
            }

            $wallet->forceFill(['balance' => $balance])->save();

            return WalletTransaction::create([
                'wallet_id' => $wallet->id, 'type' => $type, 'amount' => $amount, 'balance_after' => $balance,
                'reference_type' => $refType, 'reference_id' => $refId, 'idempotency_key' => $key,
                'actor_id' => $actor?->id, 'note' => $note,
            ]);
        }, 3);
    }
}
