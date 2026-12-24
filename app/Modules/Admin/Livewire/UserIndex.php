<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('اعضا و کاربران')]
class UserIndex extends Component
{
    use WithZaryabPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    /** Runs on every request, including Livewire updates. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('members.view'), 403);
    }

    public function render()
    {
        $users = User::query()
            ->with('roles')
            ->when(trim($this->search) !== '', fn (Builder $q) => $this->applySearch($q, trim($this->search)))
            ->when(array_key_exists($this->role, config('zaryab-permissions.roles')), fn (Builder $q) => $q->role($this->role))
            ->when(UserStatus::tryFrom($this->status), fn (Builder $q, UserStatus $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(20);

        return view('admin.users.index', [
            'users' => $users,
            'roles' => config('zaryab-permissions.roles'),
            'statuses' => UserStatus::cases(),
        ]);
    }

    /** Exact match on mobile and prefix match on names. */
    private function applySearch(Builder $query, string $term): void
    {
        $mobile = Mobile::normalize($term);

        if ($mobile !== null) {
            $query->where('mobile', $mobile);

            return;
        }

        $term = Digits::toLatin($term);
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        $query->where(fn (Builder $q) => $q
            ->where('first_name', 'like', $like)
            ->orWhere('last_name', 'like', $like)
            ->when(ctype_digit($term), fn (Builder $q) => $q->orWhere('id', (int) $term)));
    }
}
