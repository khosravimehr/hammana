<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CenterAccess;
use App\Modules\Counseling\Services\CounselorRegistry;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The center's counselors with their approval status and on/off switch. */
#[Layout('components.layouts.app')]
#[Title('مشاوران مرکز')]
class CounselorList extends Component
{
    use WorksInCenter;

    public string $status = '';

    protected function centerLevel(): string
    {
        return 'any';   // reception staff reach schedules from here
    }

    public function toggle(int $id, CounselorRegistry $registry): void
    {
        $counselor = $registry->find($this->center(), $id);
        $registry->setActive($counselor, ! $counselor->is_active, Auth::user());
    }

    public function render(CenterAccess $access)
    {
        $center = $this->center();

        return view('counseling.center.counselors', [
            'center' => $center,
            'manages' => $access->membership(Auth::user())->role->managesCenter(),
            'counselors' => Counselor::with('methods')->where('counseling_center_id', $center->id)
                ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))->orderBy('last_name')->get(),
            'statuses' => collect(ApprovalStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ]);
    }
}
