<?php

namespace Tests\Feature\Referrals;

use App\Models\User;
use App\Modules\Accounts\Models\LegalDocument;
use App\Modules\Admin\Livewire\SettingsEditor;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Referrals\Livewire\ReferralsPage;
use App\Modules\Referrals\Models\Referral;
use App\Modules\Referrals\Models\ReferralReward;
use App\Modules\Referrals\Services\ReferralService;
use App\Modules\Wallet\Services\WalletLedger;
use App\Support\Settings\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ReferralTest extends TestCase
{
    private int $seq = 0;

    private function verifiedReferrer(array $attributes = []): User
    {
        $user = $this->member($attributes);
        $this->verifyIdentity($user);

        return $user;
    }

    public function test_both_sender_checks_are_required_even_for_direct_submissions(): void
    {
        foreach ([null, 'A', 'B'] as $service) {
            $sender = $this->member();
            if ($service) {
                \App\Modules\Identity\Models\IdentityVerification::updateOrCreate(['user_id' => $sender->id, 'service' => $service], [])
                    ->forceFill(['status' => 'verified', 'verified_at' => now()])->save();
            }

            Livewire::actingAs($sender)->test(ReferralsPage::class)
                ->assertSee('احراز هویت شما')->assertSee(route('identity'))
                ->assertDontSee('wire:submit="invite"', false)
                ->set('mobile', '09351112233')->call('invite')->assertHasErrors('mobile');
            $this->assertSame(0, Referral::count());
            $this->assertNull($this->sms->latestFor('09351112233'));
        }
    }

    private function svc(): ReferralService
    {
        return app(ReferralService::class);
    }

    /** Invites a fresh mobile and registers that person (not yet genuine). */
    private function inviteAndRegister(User $referrer): User
    {
        $mobile = '0935'.str_pad((string) (1000000 + $this->seq++), 7, '0', STR_PAD_LEFT);
        $this->svc()->invite($referrer, $mobile);
        $invitee = $this->member(['mobile' => $mobile]);
        event(new Registered($invitee));

        return $invitee;
    }

    /** Makes the invitee genuine: complete profile and verified identity. */
    private function makeGenuine(User $invitee): void
    {
        $this->giveCompleteProfile($invitee);
        $this->verifyIdentity($invitee);
        $this->svc()->evaluate($invitee);
    }

    public function test_both_sides_see_qualification_requirements_until_success(): void
    {
        $sender = $this->verifiedReferrer();
        $this->actingAs($sender)->get(route('referrals'))
            ->assertSee('۵ دعوت موفق')->assertSee('اطلاعات پروفایلش را کامل کند')
            ->assertSee('هر دو مرحلهٔ احراز هویت');
        $this->get(route('dashboard'))->assertDontSee('ثبت‌نام به‌تنهایی کافی نیست');
        $friend = $this->inviteAndRegister($sender);
        $this->actingAs($friend)->get(route('dashboard'))->assertSee('۵ دعوت موفق دوستتان')
            ->assertSee('تکمیل پروفایل')->assertSee('هر دو مرحلهٔ احراز هویت');
        $friend->profile()->update(['completed_at' => now()]);
        $this->svc()->evaluate($friend);
        $this->get(route('dashboard'))->assertSee('ثبت‌نام به‌تنهایی کافی نیست');
        $this->verifyIdentity($friend);
        $this->svc()->evaluate($friend);
        $this->get(route('dashboard'))->assertDontSee('ثبت‌نام به‌تنهایی کافی نیست');
    }

    public function test_invitation_reminder_appears_only_after_phone_verification(): void
    {
        $mobile = '09351112233';
        $this->svc()->invite($this->verifiedReferrer(), $mobile);
        $form = Livewire::test(\App\Modules\Accounts\Livewire\Register::class)
            ->set('mobile', $mobile)->set('acceptTerms', true)->call('sendCode')
            ->assertDontSee('ثبت‌نام به‌تنهایی کافی نیست');
        $form->set('code', $this->lastCodeFor($mobile))->call('verifyCode')
            ->assertSee('ثبت‌نام به‌تنهایی کافی نیست');
    }

    public function test_inviting_sends_the_configured_sms(): void
    {
        app(Settings::class)->set('referrals.invite_message', ':name شما را دعوت کرده است: :link');
        $referrer = $this->verifiedReferrer(['first_name' => 'مریم']);

        Livewire::actingAs($referrer)->test(ReferralsPage::class)->set('includeName', true)->set('mobile', '۰۹۳۵ ۱۱۱ ۲۲۳۳')->call('invite')->assertHasNoErrors();

        $sms = $this->sms->latestFor('09351112233');
        $this->assertStringContainsString('مریم شما را دعوت کرده است', $sms['text']);
        $this->assertStringContainsString(route('register'), $sms['text']);
        $referral = Referral::sole();
        $this->assertSame('invited', $referral->status);
        $this->assertDatabaseMissing('referrals', ['invitee_mobile_masked' => '09351112233']);
    }

    public function test_the_name_is_left_out_unless_the_member_chooses_it(): void
    {
        $referrer = $this->verifiedReferrer(['first_name' => 'مریم']);

        $page = Livewire::actingAs($referrer)->test(ReferralsPage::class)
            ->assertSet('includeName', false)
            ->assertSee('یکی از دوستانتان');                       // preview of the default text
        $page->set('includeName', true)->assertSee('مریم شما را به هم‌مانا');   // preview follows the choice
        $page->set('includeName', false)->set('mobile', '09351112244')->call('invite')->assertHasNoErrors();

        $text = $this->sms->latestFor('09351112244')['text'];
        $this->assertStringContainsString('یکی از دوستانتان', $text);
        $this->assertStringNotContainsString('مریم', $text);
        $this->assertStringContainsString(route('register'), $text);

        // Even if an admin puts :name into the anonymous text, the name stays out.
        app(Settings::class)->set('referrals.invite_message_anonymous', ':name شما را دعوت کرده است: :link');
        $page->set('mobile', '09351112255')->call('invite')->assertHasNoErrors();
        $this->assertStringNotContainsString('مریم', $this->sms->latestFor('09351112255')['text']);
    }

    public function test_invitation_abuse_is_refused(): void
    {
        $referrer = $this->verifiedReferrer();
        $existing = $this->member();
        $other = $this->verifiedReferrer();
        $page = Livewire::actingAs($referrer)->test(ReferralsPage::class);

        $page->set('mobile', $referrer->mobile)->call('invite')->assertHasErrors('mobile');   // self
        $page->set('mobile', $existing->mobile)->call('invite')->assertHasErrors('mobile');   // already a member
        $page->set('mobile', 'abc')->call('invite')->assertHasErrors('mobile');

        $this->svc()->invite($other, '09359998877');
        $page->set('mobile', '09359998877')->call('invite')->assertHasErrors('mobile');   // already invited by someone

        app(Settings::class)->set('referrals.max_invites_per_day', 1);
        $page->set('mobile', '09350000001')->call('invite')->assertHasNoErrors();
        $page->set('mobile', '09350000002')->call('invite')->assertHasErrors('mobile');
        $this->assertSame(2, Referral::count());
    }

    public function test_only_genuine_members_qualify(): void
    {
        $referrer = $this->verifiedReferrer();
        $invitee = $this->inviteAndRegister($referrer);

        $referral = Referral::sole();
        $this->assertSame('registered', $referral->status);
        $this->assertSame($invitee->id, $referral->invitee_user_id);

        $this->svc()->evaluate($invitee);
        $this->assertSame('registered', $referral->fresh()->status, 'Registration alone is not a successful referral.');

        $this->makeGenuine($invitee);
        $this->assertSame('qualified', $referral->fresh()->status);
    }

    public function test_configured_rewards_appear_in_my_credits_only_after_the_group_qualifies(): void
    {
        Livewire::actingAs($this->staff('administrator'))->test(SettingsEditor::class)
            ->set('values.referrals__threshold', 2)
            ->set('values.referrals__reward_days', 17)
            ->set('values.referrals__credits_per_friend', 3)
            ->call('save')->assertHasNoErrors();

        $sender = $this->verifiedReferrer();
        $ledger = app(CreditLedger::class);
        $before = $ledger->available($sender->id);
        $this->makeGenuine($this->inviteAndRegister($sender));
        $friend = $this->inviteAndRegister($sender);
        $this->giveCompleteProfile($friend);
        $this->svc()->evaluate($friend);
        $this->assertSame(0, ReferralReward::count());
        $this->assertSame($before, $ledger->available($sender->id));

        $this->verifyIdentity($friend);
        $this->svc()->evaluate($friend);
        $this->svc()->reward($sender->id);
        $this->assertSame($before + 6, $ledger->available($sender->id));
        $end = app(MembershipService::class)->endsAt($sender->id);
        app(Settings::class)->set('referrals.credits_per_friend', 1);
        $this->actingAs($sender)->get(route('credits'))->assertOk()
            ->assertSee('۱۷ روز عضویت و ۶ اعتبار معرفی')->assertSee(fa_date($end, 'j F Y'));
        $this->actingAs($friend)->get(route('credits'))->assertOk()->assertDontSee('۱۷ روز عضویت و ۶ اعتبار معرفی');
        $this->travelTo($end->addMinute());
        $this->assertSame(0, $ledger->available($sender->id));
    }

    public function test_scheduler_applies_a_lower_threshold_to_unused_referrals_once(): void
    {
        $sender = $this->verifiedReferrer();
        $this->makeGenuine($this->inviteAndRegister($sender));
        $this->assertSame(0, ReferralReward::count());
        app(Settings::class)->set('referrals.threshold', 1);
        $this->artisan('referrals:evaluate')->assertSuccessful();
        $this->artisan('referrals:evaluate')->assertSuccessful();
        $this->assertSame(1, ReferralReward::count());
        $this->assertSame(1, app(CreditLedger::class)->available($sender->id));
    }

    public function test_every_five_qualified_referrals_add_thirty_days_and_progress_carries_over(): void
    {
        $referrer = $this->verifiedReferrer();
        event(new Registered($referrer));
        $creditsBefore = app(CreditLedger::class)->available($referrer->id);
        $endBefore = app(MembershipService::class)->endsAt($referrer->id);

        for ($i = 0; $i < 7; $i++) {
            $this->makeGenuine($this->inviteAndRegister($referrer));
        }

        $this->assertSame(1, ReferralReward::count());
        $this->assertSame($creditsBefore + 5, app(CreditLedger::class)->available($referrer->id));
        $this->assertEquals($endBefore->addDays(30), app(MembershipService::class)->endsAt($referrer->id));
        $progress = $this->svc()->progress($referrer);
        $this->assertSame(['qualified' => 7, 'toward_next' => 2, 'threshold' => 5, 'rewards' => 1], $progress);

        // Re-running evaluation never rewards twice.
        $this->svc()->reward($referrer->id);
        $this->artisan('referrals:evaluate')->assertSuccessful();
        $this->assertSame(1, ReferralReward::count());

        for ($i = 0; $i < 3; $i++) {
            $this->makeGenuine($this->inviteAndRegister($referrer));
        }
        $this->assertSame(2, ReferralReward::count());
        $this->assertSame(0, $this->svc()->progress($referrer)['toward_next']);
        $this->assertSame(0, app(WalletLedger::class)->balance($referrer->id), 'Referral rewards never affect cash.');
    }

    public function test_staff_can_reject_and_see_flags(): void
    {
        $referrer = $this->verifiedReferrer();
        $invitee = $this->inviteAndRegister($referrer);
        foreach ([$referrer, $invitee] as $u) {
            DB::table('user_consents')->insert([
                'user_id' => $u->id, 'legal_document_id' => LegalDocument::first()->id,
                'accepted_at' => now(), 'ip' => '10.0.0.7',
            ]);
        }

        $referral = Referral::sole();
        $this->assertContains('same_ip', $this->svc()->flags($referral));
        $this->actingAs($this->staff('support_operator'))->get('/admin/referrals')->assertOk()->assertSee('IP مشترک');

        $this->svc()->reject($referral, $this->staff('administrator'), 'حساب‌های مرتبط');
        $this->assertSame('rejected', $referral->fresh()->status);
        $this->makeGenuine($invitee);
        $this->assertSame('rejected', $referral->fresh()->status);
    }
}
