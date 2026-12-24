<?php

namespace App\Modules\Membership\Services;

use App\Models\User;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Models\CreditLot;
use App\Modules\Membership\Models\Membership;
use App\Modules\Membership\Models\MembershipPackage;
use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Exceptions\InsufficientFunds;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Memberships (spec §11, ARCHITECTURE §8.2–8.3, 8.8–8.9).
 * - A member is "a member" while a non-revoked period covers now. New periods start when
 *   the latest one ends (they stack), so buying early never loses days.
 * - The package is paid from the wallet; when the balance is short the member pays the
 *   difference at the gateway and the purchase completes after the verified payment.
 * - Trial: a period plus trial credits that expire with it. Credit and cash ledgers stay separate.
 */
class MembershipService
{
    public function __construct(
        private readonly CreditLedger $credits,
        private readonly WalletLedger $wallet,
        private readonly AuditLogger $audit,
    ) {}

    public function isActive(int $userId): bool
    {
        return Membership::where('user_id', $userId)->whereNull('revoked_at')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->exists();
    }

    /** End of the membership time the member has (including future, stacked periods). */
    public function endsAt(int $userId): ?CarbonImmutable
    {
        $end = Membership::where('user_id', $userId)->whereNull('revoked_at')->where('ends_at', '>', now())->max('ends_at');

        return $end ? CarbonImmutable::parse($end) : null;
    }

    /** Current period's source ("trial", "package" …) or null. */
    public function currentSource(int $userId): ?string
    {
        return Membership::where('user_id', $userId)->whereNull('revoked_at')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->orderBy('starts_at')->value('source');
    }

    /** Adds a period after the member's latest one. Idempotent per source reference. */
    public function extend(int $userId, int $days, string $source, string $sourceType, int $sourceId, ?string $note = null): Membership
    {
        return DB::transaction(function () use ($userId, $days, $source, $sourceType, $sourceId, $note) {
            // Serialise period changes per member on their credit account row.
            $this->credits->lockAccounts([$userId]);

            $existing = Membership::where(['user_id' => $userId, 'source' => $source, 'source_type' => $sourceType, 'source_id' => $sourceId])->first();
            if ($existing) {
                return $existing;
            }

            $start = $this->endsAt($userId) ?? CarbonImmutable::now();

            return Membership::create([
                'user_id' => $userId, 'source' => $source, 'starts_at' => $start, 'ends_at' => $start->addDays($days),
                'source_type' => $sourceType, 'source_id' => $sourceId, 'note' => $note,
            ]);
        }, 3);
    }

    /** Trial for a new member: the period and the trial credits that end with it. Once per member. */
    public function startTrial(User $user): void
    {
        $days = (int) setting('membership.trial_days');
        if (! $user->isMember() || $days < 1) {
            return;
        }

        $period = $this->extend($user->id, $days, 'trial', 'trial', $user->id, 'دوره آزمایشی');
        $amount = (int) setting('membership.trial_credits');
        if ($amount > 0) {
            $this->credits->grant($user->id, LotKind::Trial, $amount, $period->ends_at, 'trial:'.$user->id, note: 'دوره آزمایشی', sourceType: 'membership', sourceId: $period->id);
        }
    }

    /**
     * Buys the current package. Paid from the wallet when possible; otherwise returns the
     * gateway URL for the difference (the purchase completes after a verified payment).
     *
     * @return array{purchase: MembershipPurchase, redirect: ?string, error: ?string}
     */
    public function buy(User $user, PaymentService $payments): array
    {
        $package = MembershipPackage::current() ?? throw new InvalidArgumentException('no_package');

        $purchase = MembershipPurchase::create([
            'user_id' => $user->id, 'membership_package_id' => $package->id,
            'price_rial' => $package->price_rial, 'status' => 'awaiting_payment',
        ]);

        if ($this->complete($purchase)) {
            return ['purchase' => $purchase->refresh(), 'redirect' => null, 'error' => null];
        }

        $short = $package->price_rial - $this->wallet->balance($user->id);
        $short = max($short, 10_000);
        $started = $payments->start($user, 'purchase', $short, $purchase->id);
        if ($started['url'] === null) {
            $purchase->forceFill(['status' => 'cancelled'])->save();
        } else {
            $purchase->forceFill(['payment_transaction_id' => $started['payment']->id])->save();
        }

        return ['purchase' => $purchase->refresh(), 'redirect' => $started['url'], 'error' => $started['error']];
    }

    /**
     * Completes an awaiting purchase if the wallet covers it: debit, membership period and
     * paid credits in one transaction. Idempotent ("purchase:{uuid}"). Returns success.
     */
    public function complete(MembershipPurchase $purchase): bool
    {
        try {
            return DB::transaction(function () use ($purchase) {
                $purchase = MembershipPurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
                if ($purchase->status === 'completed') {
                    return true;
                }
                if ($purchase->status !== 'awaiting_payment') {
                    return false;
                }

                $package = $purchase->package;
                $walletTx = $this->wallet->debit($purchase->user_id, $purchase->price_rial, WalletTxType::Purchase, "purchase:{$purchase->uuid}", 'membership_purchase', $purchase->id);
                $period = $this->extend($purchase->user_id, $package->validity_days, 'package', 'membership_purchase', $purchase->id, $package->title);
                $grant = $this->credits->grant(
                    $purchase->user_id, LotKind::Paid, $package->credits,
                    $package->credits_expire ? $period->ends_at : null,
                    "purchase:{$purchase->uuid}:credits", note: $package->title, sourceType: 'membership_purchase', sourceId: $purchase->id,
                );

                $purchase->forceFill([
                    'status' => 'completed', 'completed_at' => now(),
                    'wallet_transaction_id' => $walletTx->id, 'membership_id' => $period->id, 'credit_lot_id' => $grant->credit_lot_id,
                ])->save();

                $this->audit->log('membership.purchased', $purchase->user, ['purchase' => $purchase->uuid, 'price_rial' => $purchase->price_rial], $purchase->user);

                return true;
            }, 3);
        } catch (InsufficientFunds) {
            return false;
        }
    }

    /**
     * Staff refund of an unused purchase (payments.refund): the price returns to the wallet,
     * the period is revoked and the purchased credits are removed. Refused once any of the
     * purchase's credits has been spent.
     */
    public function refund(MembershipPurchase $purchase, User $actor, string $reason): void
    {
        if (! $actor->can('payments.refund')) {
            throw new AuthorizationException;
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidArgumentException('reason');
        }

        DB::transaction(function () use ($purchase, $actor, $reason) {
            $purchase = MembershipPurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($purchase->status !== 'completed') {
                throw new InvalidArgumentException('not_refundable');
            }

            $lot = CreditLot::whereKey($purchase->credit_lot_id)->lockForUpdate()->first();
            if ($lot && $lot->remaining < $lot->amount) {
                throw new InvalidArgumentException('credits_used');
            }

            if ($lot && $lot->remaining > 0) {
                $this->credits->removeLot($lot, $actor, 'بازپرداخت خرید: '.$reason);
            }
            Membership::whereKey($purchase->membership_id)->update(['revoked_at' => now()]);
            $this->wallet->credit($purchase->user_id, $purchase->price_rial, WalletTxType::Refund, "purchase:{$purchase->uuid}:refund", 'membership_purchase', $purchase->id, $actor, $reason);

            $purchase->forceFill(['status' => 'refunded', 'refunded_at' => now(), 'refunded_by' => $actor->id, 'refund_reason' => $reason])->save();
        }, 3);

        $this->audit->log('membership.refunded', $purchase->user, ['purchase' => $purchase->uuid, 'reason' => $reason], $actor);
    }

    /**
     * Saves the package as a new version (membership.manage); earlier purchases keep the
     * version they bought. Only one version is active.
     *
     * @param  array{title: string, price_rial: int, credits: int, validity_days: int, credits_expire: bool, is_active: bool}  $data
     */
    public function savePackage(array $data, User $actor): MembershipPackage
    {
        if (! $actor->can('membership.manage')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($data, $actor) {
            MembershipPackage::where('is_active', true)->update(['is_active' => false]);
            $package = MembershipPackage::create([...$data, 'created_by' => $actor->id]);
            $this->audit->log('membership.package_saved', $package, [
                'price_rial' => $package->price_rial, 'credits' => $package->credits, 'validity_days' => $package->validity_days, 'active' => $package->is_active,
            ], $actor);

            return $package;
        });
    }

    /** Staff gift of membership days (membership.manage), audited. */
    public function grantDays(User $member, int $days, string $note, User $actor): Membership
    {
        if (! $actor->can('membership.manage')) {
            throw new AuthorizationException;
        }

        $period = $this->extend($member->id, $days, 'admin', 'admin_grant', random_int(1, PHP_INT_MAX), $note);
        $this->audit->log('membership.days_granted', $member, ['days' => $days, 'note' => $note], $actor);

        return $period;
    }
}
