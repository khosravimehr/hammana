<?php

namespace App\Modules\Membership\Listeners;

use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Events\PaymentSucceeded;

/** A verified top-up for a purchase completes that purchase from the wallet. */
class CompletePurchaseAfterPayment
{
    public function __construct(private readonly MembershipService $memberships) {}

    public function handle(PaymentSucceeded $event): void
    {
        if ($event->payment->purpose !== 'purchase' || $event->payment->purchase_id === null) {
            return;
        }

        $purchase = MembershipPurchase::find($event->payment->purchase_id);
        if ($purchase !== null) {
            // If it cannot complete (e.g. price changed), the money simply stays in the wallet.
            $this->memberships->complete($purchase);
        }
    }
}
