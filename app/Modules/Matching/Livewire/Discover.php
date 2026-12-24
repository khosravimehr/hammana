<?php

namespace App\Modules\Matching\Livewire;

use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Enums\Education;
use App\Modules\Members\Enums\MaritalStatus;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\Province;
use App\Modules\Members\Services\RelationshipService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('آشنایی با اعضا')]
class Discover extends Component
{
    use WithZaryabPagination;

    #[Url(except: 'best')]
    public string $sort = 'best';

    #[Url(as: 'min', except: '')]
    public string $age_min = '';

    #[Url(as: 'max', except: '')]
    public string $age_max = '';

    #[Url(as: 'province', except: '')]
    public string $province_id = '';

    #[Url(as: 'city', except: '')]
    public string $city_id = '';

    /** @var list<string> */
    #[Url(except: [])]
    public array $education = [];

    /** @var list<string> */
    #[Url(as: 'marital', except: [])]
    public array $marital_status = [];

    #[Url(as: 'hmin', except: '')]
    public string $height_min = '';

    #[Url(as: 'hmax', except: '')]
    public string $height_max = '';

    #[Url(as: 'verified', except: false)]
    public bool $verified_only = false;

    #[Url(as: 'photo', except: false)]
    public bool $with_photo = false;

    /** @var array<string, string> */
    #[Url(except: [])]
    public array $attr = [];

    public function updated(string $property): void
    {
        if ($property === 'province_id') {
            $this->city_id = '';
        }
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('age_min', 'age_max', 'province_id', 'city_id', 'education', 'marital_status', 'height_min', 'height_max', 'verified_only', 'with_photo', 'attr');
        $this->resetPage();
    }

    public function toggleFavorite(string $publicId, RelationshipService $relationships): void
    {
        $targetId = MemberProfile::where('public_id', $publicId)->value('user_id');
        if ($targetId !== null) {
            $relationships->toggleFavorite(Auth::user(), (int) $targetId);
        }
    }

    public function render(DiscoveryService $discovery)
    {
        $viewer = Auth::user();
        $blocker = $discovery->browseBlocker($viewer);

        $results = $blocker === null
            ? $discovery->search($viewer, [
                'age_min' => $this->age_min, 'age_max' => $this->age_max,
                'province_id' => $this->province_id, 'city_id' => $this->city_id,
                'education' => $this->education, 'marital_status' => $this->marital_status,
                'height_min' => $this->height_min, 'height_max' => $this->height_max,
                'verified_only' => $this->verified_only, 'with_photo' => $this->with_photo,
                'attr' => $this->attr,
            ], $this->sort === 'newest' ? 'newest' : 'best', $this->getPage())->withPath(route('discover'))
            : null;

        return view('matching.discover', [
            'blocker' => $blocker,
            'results' => $results,
            'provinces' => Province::orderBy('sort_order')->get(['id', 'name']),
            'cities' => $this->province_id !== '' ? City::where('province_id', (int) $this->province_id)->orderByDesc('is_capital')->orderBy('name')->get(['id', 'name']) : collect(),
            'educations' => Education::options(),
            'maritalStatuses' => MaritalStatus::options(),
            'attributeFilters' => $discovery->filterableAttributes(),
            'activeFilters' => collect([$this->age_min, $this->age_max, $this->province_id, $this->height_min, $this->height_max])->filter()->count()
                + count($this->education) + count($this->marital_status) + (int) $this->verified_only + (int) $this->with_photo + count(array_filter($this->attr, 'filled')),
        ]);
    }
}
