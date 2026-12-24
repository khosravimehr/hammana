<?php

namespace App\Modules\Wallet\Http\Controllers;

use App\Modules\Wallet\Enums\PaymentStatus;
use App\Modules\Wallet\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gateway return URL. The query string only identifies the payment; the result comes
 * from server-to-server verification in PaymentService. Repeated calls are harmless.
 */
class PaymentCallbackController
{
    public function __invoke(Request $request, string $gateway, PaymentService $payments): RedirectResponse
    {
        $payment = $payments->handleCallback($gateway, $request->query());

        if ($payment === null) {
            return redirect()->route('wallet')->with('error', 'پرداخت پیدا نشد. اگر مبلغی از حساب شما کم شده، تا ۷۲ ساعت به حساب بانکی‌تان برمی‌گردد.');
        }

        $target = $payment->purpose === 'purchase' ? 'membership' : 'wallet';

        return match ($payment->status) {
            PaymentStatus::Paid => redirect()->route($target)->with('status', $payment->purpose === 'purchase'
                ? 'پرداخت موفق بود و بسته عضویت فعال شد. کد پیگیری: '.$payment->gateway_ref
                : 'کیف پول شارژ شد. کد پیگیری: '.$payment->gateway_ref),
            PaymentStatus::Cancelled => redirect()->route($target)->with('error', 'پرداخت لغو شد و مبلغی کسر نشد.'),
            PaymentStatus::Failed => redirect()->route($target)->with('error', 'پرداخت تأیید نشد. اگر مبلغی از حساب شما کم شده، طبق قوانین بانکی به حساب شما برمی‌گردد.'),
            default => redirect()->route($target)->with('status', 'نتیجه پرداخت در حال بررسی است و تا چند دقیقه دیگر در کیف پول نمایش داده می‌شود.'),
        };
    }
}
