<?php

namespace App\Modules\Wallet\Gateways;

use App\Modules\Wallet\Contracts\PaymentGateway;
use App\Modules\Wallet\Models\PaymentTransaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * LOCAL/TEST ONLY (refused in production): a pretend bank at /_dev/bank/{authority}
 * with "pay" and "cancel" buttons. Verification reads what the pretend bank recorded,
 * so a forged callback with Status=OK is still not "paid".
 */
class FakeGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'درگاه آزمایشی';
    }

    public function initiate(PaymentTransaction $payment, string $callbackUrl): GatewayRedirect
    {
        $authority = 'FAKE'.Str::upper(Str::random(16));
        Cache::put("fakebank:{$authority}", ['amount' => $payment->amount_rial, 'callback' => $callbackUrl, 'state' => 'open'], now()->addHour());

        return new GatewayRedirect(route('dev.bank', $authority), $authority);
    }

    public function authorityFromCallback(array $payload): ?string
    {
        return isset($payload['Authority']) && is_string($payload['Authority']) ? $payload['Authority'] : null;
    }

    public function verify(PaymentTransaction $payment, array $payload): GatewayVerification
    {
        $state = Cache::get("fakebank:{$payment->authority}");

        if (! is_array($state) || $state['amount'] !== $payment->amount_rial) {
            return GatewayVerification::failed('unknown_authority');
        }

        return match ($state['state']) {
            'paid' => GatewayVerification::paid('FAKE-REF-'.substr($payment->authority, -8), '6037-99**-****-'.random_int(1000, 9999)),
            'cancelled' => GatewayVerification::cancelled(),
            default => GatewayVerification::unknown('not_paid_yet'),
        };
    }

    /** Called by the pretend bank page. */
    public static function settle(string $authority, bool $paid): ?string
    {
        $state = Cache::get("fakebank:{$authority}");
        if (! is_array($state) || $state['state'] !== 'open') {
            return null;
        }
        $state['state'] = $paid ? 'paid' : 'cancelled';
        Cache::put("fakebank:{$authority}", $state, now()->addHour());

        return $state['callback'].'?'.http_build_query(['Authority' => $authority, 'Status' => $paid ? 'OK' : 'NOK']);
    }
}
