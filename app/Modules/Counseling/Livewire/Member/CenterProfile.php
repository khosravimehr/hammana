<?php

namespace App\Modules\Counseling\Livewire\Member;

use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Support\CounselingCatalog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** A center's public profile and its bookable counselors (public fields only). */
#[Layout('components.layouts.app')]
class CenterProfile extends Component
{
    #[Locked]
    public int $centerId;

    public function mount(int $center): void
    {
        $this->centerId = CounselingCenter::operational()->findOrFail($center)->id;
    }

    public function render()
    {
        $center = CounselingCenter::operational()->with('city.province')->findOrFail($this->centerId);

        return view('counseling.member.center', [
            'center' => $center,
            'counselors' => Counselor::bookable()->with('methods')->where('counseling_center_id', $center->id)
                ->scheduledFor()->orderBy('last_name')->get()->filter(fn ($c) => $c->enabledMethods() !== []),
            'types' => CounselingCatalog::CENTER_TYPES,
            'specialties' => CounselingCatalog::SPECIALTIES,
            'degrees' => CounselingCatalog::DEGREES,
        ])->title($center->name);
    }
}
