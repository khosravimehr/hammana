<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Referrals\Models\Referral;
use App\Modules\Referrals\Services\ReferralService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('معرفی دوستان')]
class ReferralsAdmin extends Component
{
    use WithZaryabPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('referrals.view'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function reject(int $id, ReferralService $referrals): void
    {
        abort_unless(Auth::user()->can('referrals.manage'), 403);

        try {
            $referrals->reject(Referral::findOrFail($id), Auth::user(), 'رد توسط کارشناس');
            $this->notice = 'معرفی نامعتبر اعلام شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'این معرفی در پاداش شمرده شده و قابل رد نیست.';
        }
    }

    public function render(ReferralService $referrals)
    {
        $rows = Referral::with(['referrer', 'invitee'])
            ->when(in_array($this->status, ['invited', 'registered', 'qualified', 'rejected'], true), fn ($q) => $q->where('status', $this->status))
            ->latest('id')->paginate(25);

        return view('admin.referrals', [
            'rows' => $rows,
            'flags' => $rows->getCollection()->mapWithKeys(fn ($r) => [$r->id => $referrals->flags($r)]),
            'counts' => Referral::toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }
}
