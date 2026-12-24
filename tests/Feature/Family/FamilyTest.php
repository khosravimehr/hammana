<?php

namespace Tests\Feature\Family;

use App\Models\User;
use App\Modules\Family\Livewire\FamilyAccess;
use App\Modules\Family\Livewire\FamilyJoin;
use App\Modules\Family\Models\FamilyParticipant;
use App\Modules\Family\Models\FamilyPermissionEvent;
use App\Modules\Family\Services\FamilyService;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Members\Models\ProfilePhoto;
use Livewire\Livewire;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    private function invite(User $member, string $mobile = '09381112233', array $sections = ['profile']): string
    {
        return app(FamilyService::class)->invite($member, 'مادر', 'mother', $mobile, $sections)['token'];
    }

    private function join(string $token, string $mobile = '09381112233'): User
    {
        $component = Livewire::test(FamilyJoin::class, ['token' => $token])->set('mobile', $mobile)->call('sendCode')->assertSet('step', 2);
        $component->set('code', $this->lastCodeFor($mobile))->call('verifyCode')->assertSet('step', 3)
            ->set('password', 'family123')->set('password_confirmation', 'family123')->call('createAccount')
            ->assertRedirect(route('family.index'));

        return User::where('mobile', $mobile)->firstOrFail();
    }

    public function test_only_authorized_relatives_see_a_limited_incoming_profile(): void
    {
        $member = $this->completeMember();
        $sender = $this->completeMember(['first_name' => 'آرشام', 'last_name' => 'شریفیان'], 'male');
        $sender->profile->update(['bio' => 'متن خصوصی فرستنده']);
        $relative = $this->join($this->invite($member, sections: ['introductions']));
        $grant = FamilyParticipant::sole();
        $service = app(FamilyService::class);
        $request = IntroductionRequest::create(['sender_id' => $sender->id, 'recipient_id' => $member->id, 'expires_at' => now()->addDay()]);
        $outgoing = $this->completeMember(['first_name' => 'کیارش'], 'male');
        IntroductionRequest::create(['sender_id' => $member->id, 'recipient_id' => $outgoing->id, 'expires_at' => now()->addDay()]);
        $this->actingAs($relative)->get('/family')->assertOk()->assertSee('آرشام')->assertSee('تهران')
            ->assertSee($sender->profile->education->label())->assertSee($sender->profile->marital_status->label())
            ->assertDontSee('کیارش')->assertDontSee('شریفیان')->assertDontSee($sender->mobile)
            ->assertDontSee('متن خصوصی فرستنده')->assertDontSee($sender->profile->public_id)
            ->assertDontSee('دیدار خانوادگی');
        $this->assertSame(['first_name', 'age', 'city', 'education', 'marital_status'], array_keys($service->incomingProfiles($relative, $grant->id)[0]));
        $this->assertSame([], $service->incomingProfiles($this->member(), $grant->id));
        $service->updatePermissions($grant, $member, ['profile']);
        $this->get('/family')->assertDontSee('آرشام');
        $service->updatePermissions($grant, $member, ['introductions']);
        $request->forceFill(['status' => 'rejected'])->save();
        $this->get('/family')->assertDontSee('آرشام');
        $request->forceFill(['status' => 'pending'])->save();
        $service->revoke($grant, $member);
        $this->get('/family')->assertDontSee('آرشام');
    }

    public function test_accepted_incoming_sender_stays_visible_beyond_reply_deadline_until_introduction_ends(): void
    {
        $member = $this->completeMember();
        $relative = $this->join($this->invite($member, sections: ['introductions']));
        $sender = $this->completeMember(['first_name' => 'آرشام'], 'male');
        $other = $this->completeMember(['first_name' => 'کیارش'], 'male');
        $incoming = IntroductionRequest::forceCreate([
            'sender_id' => $sender->id, 'recipient_id' => $member->id,
            'status' => 'accepted', 'expires_at' => now()->subDay(),
        ]);
        IntroductionRequest::forceCreate([
            'sender_id' => $member->id, 'recipient_id' => $other->id,
            'status' => 'accepted', 'expires_at' => now()->addDay(),
        ]);
        $this->actingAs($relative)->get('/family')->assertOk()->assertSee('خلاصه پروفایل فرستندگان')
            ->assertSee('آرشام')->assertDontSee('کیارش')->assertDontSee($sender->mobile);
        $incoming->forceFill(['status' => 'withdrawn'])->save();
        $this->get('/family')->assertDontSee('آرشام')->assertSee('پروفایل قابل نمایشی');
    }

    public function test_expired_suspended_and_blocked_senders_are_hidden_from_family(): void
    {
        $member = $this->completeMember();
        $relative = $this->join($this->invite($member, sections: ['introductions']));
        $sender = $this->completeMember(['first_name' => 'آرشام'], 'male');
        $request = IntroductionRequest::create(['sender_id' => $sender->id, 'recipient_id' => $member->id, 'expires_at' => now()->subMinute()]);
        $this->actingAs($relative)->get('/family')->assertOk()->assertDontSee('آرشام');
        $request->update(['expires_at' => now()->addDay()]);
        $sender->forceFill(['status' => 'suspended'])->save();
        $this->get('/family')->assertDontSee('آرشام');
        $sender->forceFill(['status' => 'active'])->save();
        $this->get('/family')->assertSee('آرشام');
        app(RelationshipService::class)->block($sender, $relative->id);
        $this->get('/family')->assertDontSee('آرشام');
    }

    public function test_member_invites_with_chosen_sections(): void
    {
        $member = $this->completeMember(['first_name' => 'مریم']);

        Livewire::actingAs($member)->test(FamilyAccess::class)
            ->set('name', 'زهرا')->set('relation', 'mother')->set('mobile', '۰۹۳۸۱۱۱۲۲۳۳')->set('sections', ['profile', 'photo'])
            ->call('invite')->assertHasNoErrors();

        $participant = FamilyParticipant::sole();
        $this->assertSame(['profile', 'photo'], $participant->permissions);
        $this->assertStringContainsString('مریم شما را برای همراهی', $this->sms->latestFor('09381112233')['text']);
        $this->assertSame('invited', FamilyPermissionEvent::sole()->event);

        Livewire::actingAs($member)->test(FamilyAccess::class)
            ->set('name', 'علی')->set('mobile', $member->mobile)->call('invite')->assertHasErrors('mobile');
    }

    public function test_relative_joins_with_otp_and_gets_a_read_only_account(): void
    {
        $member = $this->completeMember();
        $token = $this->invite($member);

        Livewire::test(FamilyJoin::class, ['token' => $token])->set('mobile', '09380000000')->call('sendCode')->assertHasErrors('mobile');

        $relative = $this->join($token);

        $this->assertTrue($relative->hasRole('family'));
        $this->assertFalse($relative->isMember());
        $this->assertSame('active', FamilyParticipant::sole()->status);
        $this->assertSame(['invited', 'accepted'], FamilyPermissionEvent::orderBy('id')->pluck('event')->all());
        $this->assertSame(route('family.index'), $relative->homeRoute());

        // Read-only: member features are closed to the relative.
        $this->actingAs($relative)->get('/discover')->assertForbidden();
        $this->actingAs($relative)->get('/requests')->assertForbidden();
        $this->actingAs($relative)->get('/messages')->assertForbidden();
    }

    public function test_relative_sees_only_granted_sections_and_never_identity_data(): void
    {
        $member = $this->completeMember(['first_name' => 'مریم', 'last_name' => 'احمدی'], nationalId: '0123456789');
        $member->profile->update(['bio' => 'به کتاب علاقه دارم']);
        $relative = $this->join($this->invite($member, sections: ['profile']));

        $html = $this->actingAs($relative)->get('/family')->assertOk()->getContent();
        $this->assertStringContainsString('به کتاب علاقه دارم', $html);
        foreach (['احمدی', '0123456789', $member->mobile] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringNotContainsString('پاسخ‌های پرسشنامه', $html);

        $photo = ProfilePhoto::create(['user_id' => $member->id, 'disk' => 'photos', 'path' => 'p.jpg', 'thumb_path' => 't.jpg', 'width' => 1, 'height' => 1, 'size_bytes' => 1, 'status' => 'approved']);
        $this->assertFalse($relative->can('view', $photo));

        $participant = FamilyParticipant::sole();
        app(FamilyService::class)->updatePermissions($participant, $member, ['profile', 'photo', 'questionnaire']);
        $this->assertTrue($relative->fresh()->can('view', $photo));
        $this->actingAs($relative)->get('/family')->assertSee('پاسخ‌های پرسشنامه');
        $this->assertSame('permissions_changed', FamilyPermissionEvent::latest('id')->first()->event);
    }

    public function test_revocation_is_immediate_and_recorded(): void
    {
        $member = $this->completeMember();
        $relative = $this->join($this->invite($member));
        $participant = FamilyParticipant::sole();

        Livewire::actingAs($member)->test(FamilyAccess::class)->call('revoke', $participant->id);

        $this->assertSame('revoked', $participant->fresh()->status);
        $this->actingAs($relative)->get('/family')->assertOk()->assertSee('دسترسی فعالی ندارید');
        $this->assertSame('revoked', FamilyPermissionEvent::latest('id')->first()->event);

        // Another member cannot touch someone else's participation.
        Livewire::actingAs($this->completeMember())->test(FamilyAccess::class)->call('revoke', $participant->id)->assertNotFound();
    }

    public function test_an_existing_account_accepts_after_signing_in(): void
    {
        $member = $this->completeMember();
        $existing = $this->member(['mobile' => '09381112233']);
        $token = $this->invite($member);

        Livewire::actingAs($existing)->test(FamilyJoin::class, ['token' => $token])->call('acceptAsCurrentUser')->assertRedirect(route('family.index'));

        $this->assertTrue($existing->fresh()->hasRole('family'));
        $this->assertTrue($existing->fresh()->isMember(), 'Their own membership is untouched.');
    }
}
