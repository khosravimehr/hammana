<?php

namespace App\Modules\Wallet\Livewire;

use App\Modules\Wallet\Models\PaymentTransaction;
use App\Modules\Wallet\Models\WalletTransaction;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use App\Support\Iran\Digits;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('کیف پول')]
class WalletPage extends Component
{
    use WithZaryabPagination;

    public string $amount = '';

    public function deposit(PaymentService $payments)
    {
        $this->amount = str_replace([',', '٬', ' '], '', Digits::toLatin($this->amount));
        $min = (int) setting('wallet.min_deposit_toman');
        $max = (int) setting('wallet.max_deposit_toman');

        $this->validate(['amount' => ['required', 'integer', "between:{$min},{$max}"]], [
            'amount.required' => 'مبلغ را وارد کنید.',
            'amount.between' => 'مبلغ باید بین '.fa_num($min).' تا '.fa_num($max).' تومان باشد.',
        ], ['amount' => 'مبلغ']);

        $started = $payments->start(Auth::user(), 'deposit', (int) $this->amount * 10);
        if ($started['url'] === null) {
            $this->addError('amount', 'درگاه پرداخت در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.');

            return null;
        }

        return $this->redirect($started['url']);
    }

    public function render(WalletLedger $wallet)
    {
        $w = $wallet->wallet(Auth::id());

        return view('wallet.page', [
            'balance' => $w->balance,
            'transactions' => WalletTransaction::where('wallet_id', $w->id)->latest('id')->paginate(15),
            'payments' => PaymentTransaction::where('user_id', Auth::id())->latest('id')->limit(10)->get(),
            'presets' => [100_000, 300_000, 500_000, 1_000_000],
        ]);
    }
}
