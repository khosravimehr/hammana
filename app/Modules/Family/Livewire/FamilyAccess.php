<?php

namespace App\Modules\Family\Livewire;

use App\Modules\Family\Models\FamilyParticipant;
use App\Modules\Family\Services\FamilyService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The member manages which relatives may see what. */
#[Layout('components.layouts.app')]
#[Title('همراهی خانواده')]
class FamilyAccess extends Component
{
    public string $name = '';

    public string $relation = 'mother';

    public string $mobile = '';

    /** @var list<string> */
    public array $sections = ['profile'];

    /** @var array<int, list<string>> participant id => sections being edited */
    public array $edit = [];

    #[Locked]
    public ?string $notice = null;

    public function mount(): void
    {
        $this->loadEdit();
    }

    public function invite(FamilyService $family): void
    {
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'relation' => ['required', Rule::in(['mother', 'father', 'sibling', 'other'])],
            'mobile' => ['required', 'string', 'max:20'],
            'sections' => ['required', 'array', 'min:1'],
        ], ['sections.required' => 'دست‌کم یک بخش را برای اشتراک انتخاب کنید.'], ['name' => 'نام', 'mobile' => 'شماره موبایل']);

        try {
            $family->invite(Auth::user(), $this->name, $this->relation, $this->mobile, $this->sections);
        } catch (InvalidArgumentException $e) {
            $this->addError('mobile', match ($e->getMessage()) {
                'invalid' => 'شماره موبایل معتبر نیست.',
                'self' => 'نمی‌توانید خودتان را دعوت کنید.',
                'duplicate' => 'این شماره قبلاً دعوت شده است.',
                'limit' => 'حداکثر '.fa_num(FamilyService::MAX_ACTIVE).' نفر از خانواده را می‌توانید دعوت کنید.',
                default => 'دعوت ممکن نیست.',
            });

            return;
        }

        $this->reset('name', 'mobile');
        $this->sections = ['profile'];
        $this->loadEdit();
        $this->notice = 'پیامک دعوت ارسال شد. پس از پذیرش، فقط بخش‌هایی را که انتخاب کرده‌اید می‌بیند.';
    }

    public function savePermissions(int $id, FamilyService $family): void
    {
        try {
            $family->updatePermissions($this->mine($id), Auth::user(), $this->edit[$id] ?? []);
            $this->notice = 'دسترسی‌ها به‌روز شد.';
        } catch (InvalidArgumentException) {
            $this->notice = 'دست‌کم یک بخش را انتخاب کنید یا دسترسی را کامل لغو کنید.';
        }
    }

    public function revoke(int $id, FamilyService $family): void
    {
        $family->revoke($this->mine($id), Auth::user());
        $this->notice = 'دسترسی لغو شد.';
    }

    public function render()
    {
        return view('family.access', [
            'participants' => FamilyParticipant::with('events.actor')->where('member_id', Auth::id())->latest('id')->get(),
            'sectionLabels' => FamilyService::SECTIONS,
        ]);
    }

    private function mine(int $id): FamilyParticipant
    {
        return FamilyParticipant::where('member_id', Auth::id())->find($id) ?? abort(404);
    }

    private function loadEdit(): void
    {
        $this->edit = FamilyParticipant::where('member_id', Auth::id())->pluck('permissions', 'id')->map(fn ($p) => is_array($p) ? $p : json_decode($p, true))->all();
    }
}
