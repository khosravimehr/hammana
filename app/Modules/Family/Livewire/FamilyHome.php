<?php

namespace App\Modules\Family\Livewire;

use App\Modules\Family\Models\FamilyParticipant;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\PhotoService;
use App\Modules\Questionnaires\Services\AnswerPresenter;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The relative's read-only view of the members who invited them. */
#[Layout('components.layouts.app')]
#[Title('همراهی خانواده')]
class FamilyHome extends Component
{
    #[Url(as: 'm', except: 0)]
    public int $participantId = 0;

    public function leave(int $id, FamilyService $family): void
    {
        $family->revoke(FamilyParticipant::where('user_id', Auth::id())->findOrFail($id), Auth::user());
        $this->participantId = 0;
    }

    public function render(FamilyService $family, PhotoService $photos)
    {
        $list = $family->viewableBy(Auth::user());
        $current = $list->firstWhere('id', $this->participantId) ?? $list->first();
        $data = null;

        if ($current) {
            $memberId = $current->member_id;
            $data = [
                'profile' => $current->can('profile') ? MemberProfile::with(['user', 'city'])->where('user_id', $memberId)->first() : null,
                'photo' => $current->can('photo') ? $photos->current($current->member) : null,
                'answers' => $current->can('questionnaire')
                    ? app(AnswerPresenter::class)->visibleTo($memberId, 'consented')
                    : null,
                'introductions' => $current->can('introductions') ? [
                    'profiles' => $family->incomingProfiles(Auth::user(), $current->id),
                    'incoming' => IntroductionRequest::where(['recipient_id' => $memberId, 'status' => 'pending'])->where('expires_at', '>', now())->count(),
                    'outgoing' => IntroductionRequest::where(['sender_id' => $memberId, 'status' => 'pending'])->where('expires_at', '>', now())->count(),
                    'accepted' => IntroductionRequest::where('status', 'accepted')->where(fn ($q) => $q->where('sender_id', $memberId)->orWhere('recipient_id', $memberId))->count(),
                ] : null,
            ];
        }

        return view('family.home', ['list' => $list, 'current' => $current, 'data' => $data]);
    }
}
