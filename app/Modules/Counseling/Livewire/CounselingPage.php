<?php

namespace App\Modules\Counseling\Livewire;

use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\Province;
use App\Support\Livewire\WithZaryabPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Members: approved, operational counseling centers with at least one bookable counselor,
 * filterable by province, city, specialty and consultation method. Public fields only.
 */
#[Layout('components.layouts.app')]
#[Title('مشاوره')]
class CounselingPage extends Component
{
    use WithZaryabPagination;

    #[Url]
    public string $province = '';

    #[Url]
    public string $city = '';

    #[Url]
    public string $specialty = '';

    #[Url]
    public string $method = '';

    public function updating(string $name): void
    {
        $this->resetPage();
        if ($name === 'province') {
            $this->city = '';
        }
    }

    public function render()
    {
        $method = ConsultationMethod::tryFrom($this->method);
        $counselorFilter = function ($q) use ($method) {
            $q->bookable()
                ->when($this->specialty !== '', fn ($q) => $q->whereJsonContains('expertise', $this->specialty))
                ->scheduledFor($method);
        };

        $centers = CounselingCenter::operational()->with('city.province')
            ->whereHas('counselors', $counselorFilter)
            ->withCount(['counselors as bookable_count' => $counselorFilter])
            ->when($this->city !== '', fn ($q) => $q->where('city_id', (int) $this->city))
            ->when($this->province !== '', fn ($q) => $q->whereHas('city', fn ($c) => $c->where('province_id', (int) $this->province)))
            ->orderBy('name')->paginate(12);

        return view('counseling.member.discover', [
            'centers' => $centers,
            'provinces' => Province::orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all(),
            'cities' => $this->province !== '' ? City::where('province_id', (int) $this->province)->orderByDesc('is_capital')->orderBy('name')->pluck('name', 'id')->all() : [],
            'specialties' => CounselingCatalog::SPECIALTIES,
            'methods' => collect(ConsultationMethod::offered())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all(),
            'types' => CounselingCatalog::CENTER_TYPES,
        ]);
    }
}
