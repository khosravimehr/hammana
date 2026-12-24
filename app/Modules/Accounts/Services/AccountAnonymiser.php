<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\UserStatus;
use App\Modules\Members\Services\PhotoService;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Erases a member's personal data while keeping the user row, so financial ledgers,
 * audit logs, consents and moderation records stay consistent (ARCHITECTURE §8.14).
 *
 * Every table that holds personal data is listed here on purpose: one place to review
 * when a module adds a new one.
 *
 * Erased: names, username, mobile, e-mail, password, profile (incl. national ID),
 * profile fields, questionnaire answers (with history, vectors, consents and pair reports), photos (files), compatibility cache,
 * favorites, blocks, notifications, sessions, linked Google accounts, OTP codes,
 * family participations, the identity subject hash, and the text of sent messages.
 * Kept: credit/wallet ledgers, payments, purchases, memberships, introductions (no
 * personal text), reports, audit logs, legal consents, counseling notes (append-only,
 * no longer reachable through the site), referral records.
 */
class AccountAnonymiser
{
    public function __construct(
        private readonly PhotoService $photos,
        private readonly AuditLogger $audit,
    ) {}

    public function anonymise(User $user): void
    {
        if ($user->anonymised_at !== null) {
            return;
        }

        // Files first (outside the transaction: a failed delete must not keep the data).
        $this->photos->removeAll($user);

        DB::transaction(function () use ($user) {
            $id = $user->id;
            $mobile = $user->mobile;

            DB::table('otp_codes')->where('mobile', $mobile)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();
            DB::table('social_accounts')->where('user_id', $id)->delete();
            DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $id)->delete();

            DB::table('member_profiles')->where('user_id', $id)->delete();
            DB::table('profile_attribute_values')->where('user_id', $id)->delete();
            // Questionnaire: answers, their history, compiled vectors, consents, progress, pair reports.
            DB::table('member_answer_history')->where('user_id', $id)->delete();
            DB::table('member_answers')->where('user_id', $id)->delete();
            DB::table('member_compatibility_vectors')->where('user_id', $id)->delete();
            DB::table('member_sensitive_consents')->where('user_id', $id)->delete();
            DB::table('member_questionnaire_progress')->where('user_id', $id)->delete();
            DB::table('compatibility_calculations')->where('user_low_id', $id)->orWhere('user_high_id', $id)->delete();
            DB::table('compatibility_results')->where('user_id', $id)->orWhere('candidate_id', $id)->delete();
            DB::table('favorites')->where('user_id', $id)->orWhere('target_id', $id)->delete();
            DB::table('blocked_members')->where('user_id', $id)->orWhere('blocked_user_id', $id)->delete();
            DB::table('identity_verifications')->where('user_id', $id)->update(['subject_hash' => null]);

            DB::table('messages')->where('sender_id', $id)->whereNull('redacted_at')
                ->update(['body' => Crypt::encryptString(''), 'redacted_at' => now()]);
            DB::table('conversations')->where('status', 'open')->where(fn ($q) => $q->where('user_a_id', $id)->orWhere('user_b_id', $id))
                ->update(['status' => 'closed', 'closed_at' => now()]);

            DB::table('family_participants')->where('status', '!=', 'revoked')
                ->where(fn ($q) => $q->where('member_id', $id)->orWhere('user_id', $id))
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'name' => '—', 'mobile_masked' => '—']);

            DB::table('counseling_consents')->where('member_id', $id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('counseling_cases')->where('member_id', $id)->whereNotIn('status', ['completed', 'declined', 'cancelled'])
                ->update(['status' => 'cancelled', 'status_note' => 'حذف حساب', 'updated_at' => now()]);
            DB::table('counseling_cases')->where('member_id', $id)->update(['member_note' => null]);

            DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $id)->delete();

            $user->forceFill([
                'first_name' => 'کاربر',
                'last_name' => 'حذف‌شده',
                'username' => 'deleted_'.$id,
                // Frees the real number for a future registration; never a valid 09… number.
                'mobile' => 'D'.str_pad((string) $id, 10, '0', STR_PAD_LEFT),
                'mobile_verified_at' => null,
                'email' => null,
                'password' => Hash::make(Str::random(40)),
                'remember_token' => null,
                'status' => UserStatus::Deleted,
                'suspension_reason' => null,
                'anonymised_at' => now(),
            ])->save();

            $this->audit->log('account.anonymised', $user, [], null);
        });

        app()->forgetScopedInstances();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
