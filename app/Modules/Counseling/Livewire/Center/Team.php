<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CenterUser;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Accounts\Rules\IranianMobile;
use App\Modules\Accounts\Rules\PersianName;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The owner adds managers and reception staff to the center (each with their own login). */
#[Layout('components.layouts.app')]
#[Title('کاربران مرکز')]
class Team extends Component
{
    use WorksInCenter;

    public string $first_name = '';

    public string $last_name = '';

    public string $mobile = '';

    public string $role = 'staff';

    protected function centerLevel(): string
    {
        return 'team';
    }

    public function add(CenterApplications $applications): void
    {
        $this->validate([
            'first_name' => ['required', 'string', 'max:60', new PersianName],
            'last_name' => ['required', 'string', 'max:80', new PersianName],
            'mobile' => ['required', new IranianMobile],
            'role' => ['required', Rule::in([CenterRole::Manager->value, CenterRole::Staff->value])],
        ], [], ['first_name' => 'نام', 'last_name' => 'نام خانوادگی', 'mobile' => 'موبایل', 'role' => 'نقش']);
        try {
            $applications->addUser($this->center(), $this->mobile, $this->first_name, $this->last_name, CenterRole::from($this->role), Auth::user());
        } catch (InvalidArgumentException $e) {
            $this->addError('mobile', $e->getMessage() === 'taken' ? 'این شماره به حساب دیگری در هم‌مانا (عضو، کارمند یا مرکز دیگر) تعلق دارد.' : 'شماره موبایل معتبر نیست.');

            return;
        }
        $this->reset('first_name', 'last_name', 'mobile');
        session()->flash('status', 'کاربر افزوده شد و پیامک تعیین رمز برایش ارسال شد.');
    }

    public function remove(int $id, CenterApplications $applications): void
    {
        $member = CenterUser::where('counseling_center_id', $this->center()->id)->findOrFail($id);
        try {
            $applications->removeUser($member, Auth::user());
        } catch (InvalidArgumentException) {
            $this->addError('team', 'نمی‌توانید حساب خودتان را حذف کنید.');
        }
    }

    public function render()
    {
        return view('counseling.center.team', [
            'members' => CenterUser::with('user')->where('counseling_center_id', $this->center()->id)->orderBy('role')->get(),
            'roles' => [CenterRole::Manager->value => CenterRole::Manager->label().' (همه امکانات به‌جز کاربران)', CenterRole::Staff->value => CenterRole::Staff->label().' (نوبت‌ها و برنامه کاری)'],
        ]);
    }
}
