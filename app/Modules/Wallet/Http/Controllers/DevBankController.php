<?php

namespace App\Modules\Wallet\Http\Controllers;

use App\Modules\Wallet\Gateways\FakeGateway;
use App\Modules\Wallet\Models\PaymentTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** LOCAL ONLY: the pretend bank page of the fake gateway (registered only for APP_ENV=local). */
class DevBankController
{
    public function show(string $authority): View
    {
        $payment = PaymentTransaction::where(['gateway' => 'fake', 'authority' => $authority])->firstOrFail();

        return view('dev.bank', ['payment' => $payment]);
    }

    public function settle(Request $request, string $authority): RedirectResponse
    {
        $url = FakeGateway::settle($authority, $request->input('action') === 'pay');
        abort_if($url === null, 404);

        return redirect()->away($url);
    }
}
