<?php

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Services\ProfileService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Member identity page: national ID entry and the status of Service A and B. */
#[Layout('components.layouts.app')]
#[Title('احراز هویت')]
class IdentityCenter extends Component
{
    /** Typed by the member; cleared right after saving (never prefilled). */
    public string $nationalId = '';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function saveNationalId(ProfileService $profiles): void
    {
        $this->validate(['nationalId' => ['required', 'string', 'max:20']], ['nationalId.required' => 'کد ملی را وارد کنید.']);

        try {
            $profiles->setNationalId(Auth::user(), $this->nationalId);
        } catch (IdentityActionRefused $e) {
            $this->addError('nationalId', $e->userMessage());

            return;
        }

        $this->nationalId = '';
        $this->flash('کد ملی ذخیره شد. اکنون می‌توانید استعلام را آغاز کنید.');
    }

    public function start(string $service, IdentityVerificationService $identity): void
    {
        $service = VerificationService::tryFrom($service) ?? abort(404);

        try {
            $identity->request(Auth::user(), $service);
        } catch (IdentityActionRefused $e) {
            $this->flash($e->userMessage(), 'danger');

            return;
        }

        $this->notice = null;
    }

    public function render(IdentityVerificationService $identity, ProfileService $profiles)
    {
        $user = Auth::user();
        $profile = $profiles->profile($user);
        $states = $identity->states($user);
        $limit = (int) setting('identity.max_member_attempts_per_day');

        return view('identity.center', [
            'user' => $user,
            'profile' => $profile,
            'states' => $states,
            'locked' => $states['A']->isVerified(),
            'directLookup' => $identity->directLookupEnabled(),
            'polling' => collect($states)->contains(fn ($s) => $s->status === VerificationStatus::Pending && ! $s->awaitingReview()),
            'attemptsLeft' => [
                'A' => max(0, $limit - $identity->memberAttemptsToday($user, VerificationService::A)),
                'B' => max(0, $limit - $identity->memberAttemptsToday($user, VerificationService::B)),
            ],
        ]);
    }

    private function flash(string $message, string $tone = 'success'): void
    {
        $this->notice = $message;
        $this->noticeTone = $tone;
    }
}
