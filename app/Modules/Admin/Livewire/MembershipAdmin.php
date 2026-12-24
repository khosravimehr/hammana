<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Membership\Models\Membership;
use App\Modules\Membership\Models\MembershipPackage;
use App\Modules\Membership\Models\MembershipPurchase;
use App\Modules\Membership\Services\MembershipService;
use App\Support\Iran\Digits;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('عضویت و بسته')]
class MembershipAdmin extends Component
{
    public string $title = '';

    public string $priceToman = '';

    public string $credits = '';

    public string $validityDays = '';

    public bool $creditsExpire = true;

    public bool $isActive = true;

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('membership.manage'), 403);
    }

    public function mount(): void
    {
        $p = MembershipPackage::current() ?? MembershipPackage::latest('id')->first();
        if ($p) {
            [$this->title, $this->priceToman, $this->credits, $this->validityDays, $this->creditsExpire, $this->isActive]
                = [$p->title, (string) intdiv($p->price_rial, 10), (string) $p->credits, (string) $p->validity_days, $p->credits_expire, $p->is_active];
        }
    }

    public function save(MembershipService $memberships): void
    {
        $this->priceToman = str_replace([',', '٬'], '', Digits::toLatin($this->priceToman));
        $this->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'priceToman' => ['required', 'integer', 'between:1000,100000000'],
            'credits' => ['required', 'integer', 'between:1,100'],
            'validityDays' => ['required', 'integer', 'between:1,730'],
        ], [], ['title' => 'عنوان', 'priceToman' => 'قیمت', 'credits' => 'اعتبار معرفی', 'validityDays' => 'مدت']);

        $memberships->savePackage([
            'title' => trim($this->title),
            'price_rial' => (int) $this->priceToman * 10,
            'credits' => (int) $this->credits,
            'validity_days' => (int) $this->validityDays,
            'credits_expire' => $this->creditsExpire,
            'is_active' => $this->isActive,
        ], Auth::user());

        $this->notice = 'نسخه تازه بسته ذخیره شد. خریدهای قبلی با نسخه خودشان باقی می‌مانند.';
    }

    public function render()
    {
        $now = now();

        return view('admin.membership', [
            'versions' => MembershipPackage::latest('id')->limit(10)->get(),
            'stats' => [
                'active' => Membership::whereNull('revoked_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->distinct('user_id')->count('user_id'),
                'trial' => Membership::whereNull('revoked_at')->where('source', 'trial')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)->count(),
                'purchases30' => MembershipPurchase::where('status', 'completed')->where('completed_at', '>', $now->copy()->subDays(30))->count(),
                'revenue30' => (int) MembershipPurchase::where('status', 'completed')->where('completed_at', '>', $now->copy()->subDays(30))->sum('price_rial'),
            ],
        ]);
    }
}
