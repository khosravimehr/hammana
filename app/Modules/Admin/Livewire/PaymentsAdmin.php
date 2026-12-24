<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Enums\PaymentStatus;
use App\Modules\Wallet\Models\PaymentTransaction;
use App\Modules\Wallet\Models\WalletTransaction;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('پرداخت‌ها و کیف پول')]
class PaymentsAdmin extends Component
{
    use WithZaryabPagination;

    #[Url(except: 'payments')]
    public string $tab = 'payments';

    #[Url(except: '')]
    public string $status = '';

    #[Locked]
    public ?int $refundId = null;

    public bool $showRefund = false;

    public string $reason = '';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('payments.view'), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function openRefund(int $id): void
    {
        abort_unless(Auth::user()->can('payments.refund'), 403);
        $this->refundId = MembershipPurchase::findOrFail($id)->id;
        $this->reason = '';
        $this->resetValidation();
        $this->showRefund = true;
    }

    public function refund(MembershipService $memberships): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'دلیل بازپرداخت را بنویسید.']);

        try {
            $memberships->refund(MembershipPurchase::findOrFail($this->refundId), Auth::user(), $this->reason);
            [$this->notice, $this->noticeTone] = ['خرید بازپرداخت شد: مبلغ به کیف پول عضو برگشت، دوره عضویت و اعتبارهای آن لغو شد.', 'success'];
        } catch (InvalidArgumentException $e) {
            [$this->notice, $this->noticeTone] = [$e->getMessage() === 'credits_used'
                ? 'بخشی از اعتبارهای این خرید مصرف شده است؛ بازپرداخت خودکار ممکن نیست.'
                : 'این خرید قابل بازپرداخت نیست.', 'danger'];
        }

        $this->reset('showRefund', 'reason', 'refundId');
    }

    public function render()
    {
        $rows = match ($this->tab) {
            'purchases' => MembershipPurchase::with(['user', 'package'])->whereIn('status', ['completed', 'refunded'])->latest('id')->paginate(25),
            'wallet' => WalletTransaction::with(['wallet', 'actor'])->latest('id')->paginate(25),
            default => PaymentTransaction::with('user')->when(PaymentStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))->latest('id')->paginate(25),
        };

        $walletOwners = $this->tab === 'wallet'
            ? User::whereIn('id', $rows->getCollection()->pluck('wallet.user_id')->unique())->get()->keyBy('id')
            : collect();

        return view('admin.payments', [
            'rows' => $rows,
            'walletOwners' => $walletOwners,
            'statuses' => PaymentStatus::cases(),
            'totals' => [
                'paid30' => (int) PaymentTransaction::where('status', 'paid')->where('verified_at', '>', now()->subDays(30))->sum('amount_rial'),
                'pending' => PaymentTransaction::whereIn('status', ['created', 'redirected'])->count(),
            ],
        ]);
    }
}
