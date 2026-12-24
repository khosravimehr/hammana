<?php

namespace App\Modules\Wallet\Services;

use App\Models\User;
use App\Modules\Wallet\Contracts\PaymentGateway;
use App\Modules\Wallet\Enums\PaymentStatus;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Events\PaymentSucceeded;
use App\Modules\Wallet\Gateways\GatewayException;
use App\Modules\Wallet\Gateways\GatewayVerification;
use App\Modules\Wallet\Models\PaymentTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Gateway payments (spec §12):
 *  1. create a payment record   2. redirect to the gateway   3. receive the callback
 *  4. verify server-to-server   5. process at most once        6. credit the wallet in one transaction
 *  7. record the reference and final status.
 * The browser callback only identifies the payment; its "Status" is never trusted.
 */
class PaymentService
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly WalletLedger $wallet) {}

    /**
     * @param  'deposit'|'purchase'  $purpose
     * @return array{payment: PaymentTransaction, url: ?string, error: ?string}
     */
    public function start(User $user, string $purpose, int $amountRial, ?int $purchaseId = null): array
    {
        if ($purpose === 'deposit') {
            $min = (int) setting('wallet.min_deposit_toman') * 10;
            $max = (int) setting('wallet.max_deposit_toman') * 10;
            if ($amountRial < $min || $amountRial > $max) {
                throw new InvalidArgumentException('amount');
            }
        }
        if ($amountRial < 10_000) { // gateways reject amounts under 1,000 Toman
            throw new InvalidArgumentException('amount');
        }

        $payment = PaymentTransaction::create([
            'user_id' => $user->id, 'purpose' => $purpose, 'purchase_id' => $purchaseId,
            'amount_rial' => $amountRial, 'gateway' => $this->gateway->key(),
        ]);

        try {
            $redirect = $this->gateway->initiate($payment, route('payments.callback', $this->gateway->key()));
        } catch (GatewayException $e) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'failure_code' => mb_substr($e->getMessage(), 0, 60)])->save();

            return ['payment' => $payment, 'url' => null, 'error' => 'gateway_unavailable'];
        }

        $payment->forceFill(['status' => PaymentStatus::Redirected, 'authority' => $redirect->authority])->save();

        return ['payment' => $payment, 'url' => $redirect->url, 'error' => null];
    }

    /** Handles the gateway callback. Returns the payment (null when unknown). */
    public function handleCallback(string $gatewayKey, array $payload): ?PaymentTransaction
    {
        if ($gatewayKey !== $this->gateway->key()) {
            return null;
        }

        $authority = $this->gateway->authorityFromCallback($payload);
        $payment = $authority ? PaymentTransaction::where(['gateway' => $gatewayKey, 'authority' => $authority])->first() : null;

        return $payment ? $this->settle($payment, $payload) : null;
    }

    /** Verifies and applies a payment's result exactly once. */
    public function settle(PaymentTransaction $payment, array $payload = []): PaymentTransaction
    {
        if ($payment->status->isFinal()) {
            return $payment;
        }

        $lock = Cache::lock("payment:{$payment->id}", 60);
        if (! $lock->get()) {
            return $payment->refresh();
        }

        try {
            $result = $this->gateway->verify($payment, $payload);
            $paid = false;

            $payment = DB::transaction(function () use ($payment, $result, &$paid) {
                $payment = PaymentTransaction::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($payment->status->isFinal()) {
                    return $payment;   // a concurrent callback finished it
                }

                $this->apply($payment, $result);
                $paid = $payment->status === PaymentStatus::Paid;

                return $payment;
            }, 3);

            if ($paid) {
                PaymentSucceeded::dispatch($payment);
            }

            return $payment;
        } finally {
            $lock->release();
        }
    }

    /** Scheduler: settles payments whose callback never arrived; old unpaid ones expire. */
    public function reconcile(): int
    {
        $count = 0;
        PaymentTransaction::whereIn('status', [PaymentStatus::Created->value, PaymentStatus::Redirected->value])
            ->where('created_at', '<', now()->subMinutes(15))->limit(200)->get()
            ->each(function (PaymentTransaction $p) use (&$count) {
                $p = $p->authority ? $this->settle($p) : $p;
                if (! $p->status->isFinal() && $p->created_at->lt(now()->subDay())) {
                    $p->forceFill(['status' => PaymentStatus::Expired])->save();
                }
                $count += $p->status->isFinal() ? 1 : 0;
            });

        return $count;
    }

    private function apply(PaymentTransaction $payment, GatewayVerification $result): void
    {
        match ($result->status) {
            'paid' => $this->markPaid($payment, $result),
            'cancelled' => $payment->forceFill(['status' => PaymentStatus::Cancelled, 'failure_code' => $result->code])->save(),
            'failed' => $payment->forceFill(['status' => PaymentStatus::Failed, 'failure_code' => $result->code])->save(),
            default => $payment->forceFill(['failure_code' => $result->code])->save(), // unknown: reconciled later
        };
    }

    private function markPaid(PaymentTransaction $payment, GatewayVerification $result): void
    {
        $tx = $this->wallet->credit($payment->user_id, $payment->amount_rial, WalletTxType::Deposit, "payment:{$payment->uuid}", 'payment', $payment->id);

        $payment->forceFill([
            'status' => PaymentStatus::Paid,
            'gateway_ref' => $result->reference,
            'card_mask' => $result->cardMask,
            'verified_at' => now(),
            'wallet_transaction_id' => $tx->id,
            'failure_code' => null,
        ])->save();
    }
}
