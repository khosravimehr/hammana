<?php

namespace App\Modules\Membership\Livewire;

use App\Modules\Membership\Models\Membership;
use App\Modules\Membership\Models\MembershipPackage;
use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('عضویت')]
class MembershipPage extends Component
{
    public bool $showBuy = false;

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function buy(MembershipService $memberships, PaymentService $payments)
    {
        $this->showBuy = false;

        try {
            $result = $memberships->buy(Auth::user(), $payments);
        } catch (InvalidArgumentException) {
            [$this->notice, $this->noticeTone] = ['در حال حاضر بسته‌ای برای فروش فعال نیست.', 'danger'];

            return null;
        }

        if ($result['purchase']->status === 'completed') {
            [$this->notice, $this->noticeTone] = ['بسته عضویت فعال شد و اعتبارهای آن به حساب شما اضافه شد.', 'success'];

            return null;
        }

        if ($result['redirect']) {
            return $this->redirect($result['redirect']);
        }

        [$this->notice, $this->noticeTone] = ['درگاه پرداخت در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.', 'danger'];

        return null;
    }

    public function render(MembershipService $memberships, WalletLedger $wallet, CreditLedger $credits)
    {
        $id = Auth::id();

        return view('membership.page', [
            'active' => $memberships->isActive($id),
            'source' => $memberships->currentSource($id),
            'endsAt' => $memberships->endsAt($id),
            'package' => MembershipPackage::current(),
            'balance' => $wallet->balance($id),
            'credits' => $credits->available($id),
            'periods' => Membership::where('user_id', $id)->latest('id')->limit(10)->get(),
            'purchases' => MembershipPurchase::with('package')->where('user_id', $id)->whereIn('status', ['completed', 'refunded'])->latest('id')->limit(10)->get(),
        ]);
    }
}
