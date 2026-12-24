<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Members\Enums\PhotoStatus;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Services\PhotoService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('بررسی عکس‌ها')]
class PhotoModeration extends Component
{
    use WithZaryabPagination;

    public const REASONS = [
        'چهره در عکس به‌وضوح دیده نمی‌شود.',
        'عکس متعلق به شخص دیگری یا چند نفره است.',
        'پوشش یا محتوای عکس با قوانین هم‌مانا سازگار نیست.',
        'عکس دارای نوشته، اطلاعات تماس یا واترمارک است.',
        'کیفیت عکس بسیار پایین است.',
    ];

    #[Url(except: 'pending')]
    public string $tab = 'pending';

    #[Locked]
    public ?string $rejecting = null;   // uuid of the photo in the reject modal

    public bool $showReject = false;

    public string $reason = '';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('photos.moderate'), 403);
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function approve(string $uuid, PhotoService $photos): void
    {
        $this->run(fn () => $photos->approve($this->photo($uuid), Auth::user()), 'عکس تأیید شد.');
    }

    public function openReject(string $uuid): void
    {
        $this->rejecting = $uuid;
        $this->reason = '';
        $this->resetValidation();
        $this->showReject = true;
    }

    public function reject(PhotoService $photos): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.required' => 'دلیل رد را بنویسید یا یکی از موارد آماده را انتخاب کنید.']);

        $this->run(fn () => $photos->reject($this->photo((string) $this->rejecting), Auth::user(), $this->reason), 'عکس رد شد و دلیل آن برای عضو نمایش داده می‌شود.');
        $this->reset('showReject', 'rejecting', 'reason');
    }

    public function render()
    {
        $query = ProfilePhoto::query()->with(['user', 'reviewer']);

        $photos = $this->tab === 'reviewed'
            ? $query->whereIn('status', [PhotoStatus::Approved->value, PhotoStatus::Rejected->value, PhotoStatus::Replaced->value])
                ->whereNotNull('reviewed_at')->latest('reviewed_at')->paginate(24)
            : $query->where('status', PhotoStatus::Pending->value)->oldest('id')->paginate(24);

        return view('admin.photos', [
            'photos' => $photos,
            'pendingCount' => ProfilePhoto::where('status', PhotoStatus::Pending->value)->count(),
            'reasons' => self::REASONS,
        ]);
    }

    private function photo(string $uuid): ProfilePhoto
    {
        return ProfilePhoto::where('uuid', $uuid)->firstOrFail();
    }

    private function run(callable $action, string $success): void
    {
        try {
            $action();
            [$this->notice, $this->noticeTone] = [$success, 'success'];
        } catch (InvalidArgumentException) {
            [$this->notice, $this->noticeTone] = ['این عکس دیگر در انتظار بررسی نیست (احتمالاً عضو آن را عوض کرده یا همکار دیگری بررسی کرده است).', 'warning'];
        }
    }
}
