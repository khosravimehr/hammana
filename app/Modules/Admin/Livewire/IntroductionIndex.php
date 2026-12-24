<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Introductions\Enums\IntroductionStatus;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('درخواست‌های آشنایی')]
class IntroductionIndex extends Component
{
    use WithZaryabPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(as: 'user', except: '')]
    public string $userId = '';

    #[Locked]
    public ?int $openId = null;

    public bool $showDetail = false;

    public string $reason = '';

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('introductions.view'), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $this->openId = IntroductionRequest::findOrFail($id)->id;
        $this->reason = '';
        $this->resetValidation();
        $this->showDetail = true;
    }

    public function close(IntroductionService $introductions): void
    {
        abort_unless(Auth::user()->can('introductions.manage'), 403);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'دلیل بستن را بنویسید.']);

        try {
            $introductions->adminClose(IntroductionRequest::findOrFail($this->openId), Auth::user(), $this->reason);
        } catch (IntroductionRefused $e) {
            $this->addError('reason', $e->userMessage());

            return;
        }

        $this->reset('showDetail', 'reason');
        $this->notice = 'درخواست بسته شد.';
    }

    public function render()
    {
        $rows = IntroductionRequest::with(['sender', 'recipient'])
            ->when(IntroductionStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))
            ->when(ctype_digit($this->userId), fn ($q) => $q->where(fn ($w) => $w->where('sender_id', (int) $this->userId)->orWhere('recipient_id', (int) $this->userId)))
            ->latest('id')->paginate(25);

        return view('admin.introductions', [
            'rows' => $rows,
            'statuses' => IntroductionStatus::cases(),
            'current' => $this->openId ? IntroductionRequest::with(['sender', 'recipient', 'history.actor'])->find($this->openId) : null,
            'counts' => IntroductionRequest::toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }
}
