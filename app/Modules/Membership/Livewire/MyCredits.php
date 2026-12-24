<?php

namespace App\Modules\Membership\Livewire;

use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Exceptions\OtpThrottled;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Membership\Exceptions\InsufficientCredits;
use App\Modules\Membership\Models\CreditLot;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Referrals\Models\ReferralReward;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('اعتبار من')]
class MyCredits extends Component
{
    use WithZaryabPagination;

    public string $recipientMobile = '';
    public string $transferAmount = '';
    public string $transferCode = '';

    #[Locked]
    public ?array $pendingTransfer = null;

    #[Locked]
    public ?string $transferNotice = null;

    public function requestTransfer(CreditLedger $ledger): void
    {
        $this->cancelTransfer();
        $mobile = Mobile::normalize($this->recipientMobile);
        if (! $mobile || $mobile === Auth::user()->mobile) {
            $this->addError('recipientMobile', 'شماره موبایل معتبر عضو دیگری را وارد کنید.');

            return;
        }
        $this->transferAmount = trim(Digits::toLatin($this->transferAmount));
        $this->validate(['transferAmount' => 'required|integer|min:1|max:2147483647'], [
            'transferAmount.*' => 'تعداد اعتبار باید عدد صحیح و مثبت باشد.',
        ]);
        $amount = (int) $this->transferAmount;
        try {
            $this->pendingTransfer = $ledger->requestTransfer($mobile, $amount);
        } catch (InsufficientCredits) {
            $this->addError('transferAmount', 'اعتبار قابل استفاده شما کافی نیست.');
        } catch (OtpThrottled $e) {
            $this->addError('transferAmount', 'برای دریافت کد جدید '.fa_num($e->retryAfterSeconds).' ثانیه صبر کنید.');
        }
    }

    public function confirmTransfer(CreditLedger $ledger): void
    {
        $code = $this->transferCode;
        $this->transferCode = '';
        $intent = $this->pendingTransfer;
        if (! $intent) {
            $this->addError('transferAmount', 'ابتدا درخواست انتقال را ثبت کنید.');

            return;
        }
        try {
            $ledger->transfer($intent['mobile'], $intent['amount'], $intent['nonce'], $code);
        } catch (InsufficientCredits|InvalidArgumentException $e) {
            $this->cancelTransfer();
            $this->addError('transferAmount', $e instanceof InsufficientCredits
                ? 'اعتبار قابل استفاده شما کافی نیست.'
                : 'انتقال به این شماره امکان‌پذیر نیست. شماره گیرنده را بررسی کنید.');

            return;
        }
        $this->cancelTransfer();
        $this->reset('recipientMobile', 'transferAmount');
        $this->resetPage();
        $this->transferNotice = fa_num($intent['amount']).' اعتبار معرفی با موفقیت منتقل شد.';
    }

    public function cancelTransfer(): void
    {
        if ($this->pendingTransfer) {
            app(OtpService::class)->cancel(Auth::user()->mobile, OtpPurpose::CreditTransfer, $this->pendingTransfer['otpId']);
        }
        $this->reset('pendingTransfer', 'transferCode', 'transferNotice');
        $this->resetValidation();
    }

    public function render(CreditLedger $ledger, MembershipService $memberships)
    {
        $account = $ledger->account(Auth::id());

        return view('membership.credits', [
            'membershipEnd' => $memberships->endsAt(Auth::id()),
            'rewardDays' => ReferralReward::where('user_id', Auth::id())->sum('days'),
            'rewardCredits' => CreditLot::where('credit_account_id', $account->id)->where('source_type', 'referral_reward')->sum('amount'),
            'available' => $ledger->available(Auth::id()),
            'lots' => CreditLot::where('credit_account_id', $account->id)->where('remaining', '>', 0)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')->orderBy('expires_at')->get(),
            'transactions' => CreditTransaction::with('lot')->where('credit_account_id', $account->id)->latest('id')->paginate(15),
        ]);
    }
}
