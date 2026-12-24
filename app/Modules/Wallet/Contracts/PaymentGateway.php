<?php

namespace App\Modules\Wallet\Contracts;

use App\Modules\Wallet\Gateways\GatewayException;
use App\Modules\Wallet\Gateways\GatewayRedirect;
use App\Modules\Wallet\Gateways\GatewayVerification;
use App\Modules\Wallet\Models\PaymentTransaction;

/** A bank/PSP gateway. No provider is hard-coded: the driver is chosen by configuration. */
interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    /** Registers the payment with the gateway and returns where to send the member. @throws GatewayException */
    public function initiate(PaymentTransaction $payment, string $callbackUrl): GatewayRedirect;

    /** The gateway's payment identifier in the callback (never trusted for the outcome). */
    public function authorityFromCallback(array $payload): ?string;

    /** Server-to-server verification; the only source of truth for success. Never throws. */
    public function verify(PaymentTransaction $payment, array $payload): GatewayVerification;
}
