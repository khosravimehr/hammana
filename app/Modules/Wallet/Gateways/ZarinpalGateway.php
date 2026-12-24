<?php

namespace App\Modules\Wallet\Gateways;

use App\Modules\Wallet\Contracts\PaymentGateway;
use App\Modules\Wallet\Models\PaymentTransaction;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Zarinpal REST v4 (https://www.zarinpal.com/docs/paymentGateway/).
 *   request: POST {api}/request.json  merchant_id, amount (IRR), currency, callback_url, description → data.code 100, data.authority
 *   pay:     {startpay}/{authority}
 *   verify:  POST {api}/verify.json   merchant_id, amount, authority → data.code 100 (paid) | 101 (already verified), ref_id, card_pan
 *   callback query: Authority, Status (OK | NOK); Status is a hint only, verify decides.
 */
class ZarinpalGateway implements PaymentGateway
{
    /** @param array{merchant_id: string, api_url: string, startpay_url: string, timeout: int} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'zarinpal';
    }

    public function label(): string
    {
        return 'زرین‌پال';
    }

    public function initiate(PaymentTransaction $payment, string $callbackUrl): GatewayRedirect
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->asJson()->timeout($this->config['timeout'])
                ->post(rtrim($this->config['api_url'], '/').'/request.json', [
                    'merchant_id' => $this->config['merchant_id'],
                    'amount' => $payment->amount_rial,
                    'currency' => 'IRR',
                    'callback_url' => $callbackUrl,
                    'description' => 'هم‌مانا - '.($payment->purpose === 'purchase' ? 'خرید بسته عضویت' : 'شارژ کیف پول'),
                ]);
        } catch (Throwable) {
            throw new GatewayException('zarinpal_unreachable');
        }

        $authority = $response->json('data.authority');
        if (! $response->successful() || ! in_array($response->json('data.code'), [100, '100'], true) || ! is_string($authority) || $authority === '') {
            $code = $response->json('errors.code');
            throw new GatewayException('zarinpal_request_'.(is_numeric($code) ? (int) $code : $response->status()));
        }

        return new GatewayRedirect(rtrim($this->config['startpay_url'], '/').'/'.$authority, $authority);
    }

    public function authorityFromCallback(array $payload): ?string
    {
        return isset($payload['Authority']) && is_string($payload['Authority']) ? $payload['Authority'] : null;
    }

    public function verify(PaymentTransaction $payment, array $payload): GatewayVerification
    {
        if (($payload['Status'] ?? null) === 'NOK') {
            return GatewayVerification::cancelled();
        }

        try {
            $response = Http::acceptJson()->withoutRedirecting()->asJson()->timeout($this->config['timeout'])
                ->post(rtrim($this->config['api_url'], '/').'/verify.json', [
                    'merchant_id' => $this->config['merchant_id'],
                    'amount' => $payment->amount_rial,
                    'authority' => $payment->authority,
                ]);
        } catch (Throwable) {
            return GatewayVerification::unknown('zarinpal_unreachable');
        }

        if (! $response->successful()) {
            return GatewayVerification::unknown('zarinpal_http_'.$response->status());
        }

        $code = $response->json('data.code') ?? $response->json('errors.code');
        if (in_array($code, [100, 101, '100', '101'], true)) {
            $reference = $response->json('data.ref_id');
            if ((! is_int($reference) && ! is_string($reference)) || ! ctype_digit((string) $reference) || (int) $reference <= 0) {
                return GatewayVerification::unknown('zarinpal_reference');
            }
            $mask = $response->json('data.card_pan');

            return GatewayVerification::paid((string) $reference, is_string($mask) && str_contains($mask, '*') ? $mask : null);
        }

        return is_numeric($code) && (int) $code < 0
            ? GatewayVerification::failed('zarinpal_'.(int) $code)
            : GatewayVerification::unknown('zarinpal_malformed');
    }
}
