<?php

namespace App\Modules\Wallet\Events;

use App\Modules\Wallet\Models\PaymentTransaction;
use Illuminate\Foundation\Events\Dispatchable;

/** Dispatched after a verified payment has been credited to the wallet (after commit). */
class PaymentSucceeded
{
    use Dispatchable;

    public function __construct(public readonly PaymentTransaction $payment) {}
}
