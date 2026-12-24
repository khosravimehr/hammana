<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Contracts\MobileOwnershipVerifier;
use App\Modules\Identity\Contracts\NationalIdentityVerifier;
use App\Modules\Identity\Enums\ProviderOutcome;
use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Events\IdentityFullyVerified;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Jobs\RunIdentityVerification;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\IdentityVerificationAttempt;
use App\Modules\Identity\Notifications\IdentityVerificationResult;
use App\Modules\Identity\Providers\ProviderResult;
use App\Modules\Members\Models\MemberProfile;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\PersianText;
use App\Support\KeyedHash;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Identity verification state machine (Service A and B).
 *
 *   unverified ──request──> pending ──provider──> verified | failed | error
 *   error ──auto retry (scheduler) / member / admin──> pending
 *   failed ──member (daily limit) / admin──> pending
 *   any ──admin override──> verified        any ──admin reset / data change──> unverified
 *
 * Every request is bound to a keyed hash of the data it checks ("subject"). A result
 * whose subject no longer matches the member's current data is discarded.
 * Provider results never mark a member as failed on a temporary error.
 */
class IdentityVerificationService
{
    /** A pending row older than this is considered stuck and re-dispatched. */
    private const STUCK_AFTER_MINUTES = 15;

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function directLookupEnabled(): bool
    {
        if (! setting('identity.direct_lookup')) {
            return false;
        }

        $drivers = [config('zaryab.identity.driver_a'), config('zaryab.identity.driver_b')];

        return ! in_array('zohal', $drivers, true) || filled(config('zaryab.identity.zohal.token'));
    }

    public function adminProvider(VerificationService $service): ?string
    {
        $driver = config('zaryab.identity.driver_'.strtolower($service->value));

        return match ($driver) {
            'fake' => app()->environment('production') ? null : 'fake',
            'zohal' => filled(config('zaryab.identity.zohal.token')) ? 'zohal' : null,
            default => null,
        };
    }

    /** Current state of a service; an unsaved "unverified" model when never requested. */
    public function state(User $user, VerificationService $service): IdentityVerification
    {
        return IdentityVerification::firstOrNew(['user_id' => $user->id, 'service' => $service->value]);
    }

    /** @return array{A: IdentityVerification, B: IdentityVerification} */
    public function states(User $user): array
    {
        $rows = IdentityVerification::where('user_id', $user->id)->get()->keyBy(fn ($v) => $v->service->value);

        return [
            'A' => $rows['A'] ?? new IdentityVerification(['user_id' => $user->id, 'service' => 'A']),
            'B' => $rows['B'] ?? new IdentityVerification(['user_id' => $user->id, 'service' => 'B']),
        ];
    }

    public function isVerified(User $user, VerificationService $service): bool
    {
        return IdentityVerification::where(['user_id' => $user->id, 'service' => $service->value, 'status' => VerificationStatus::Verified->value])->exists();
    }

    /** The gate for sending introduction requests (Phase 4): both A and B verified. */
    public function isFullyVerified(User $user): bool
    {
        return IdentityVerification::where('user_id', $user->id)
            ->where('status', VerificationStatus::Verified->value)
            ->whereIn('service', ['A', 'B'])
            ->count() === 2;
    }

    /** Names, birth date and national ID are locked once Service A is verified. */
    public function identityLocked(User $user): bool
    {
        return $this->isVerified($user, VerificationService::A);
    }

    /** Attempts the member started in the last 24 hours, and the daily allowance. */
    public function memberAttemptsToday(User $user, VerificationService $service): int
    {
        return IdentityVerificationAttempt::where(['user_id' => $user->id, 'service' => $service->value, 'trigger' => 'member'])
            ->where('created_at', '>=', now()->subDay())
            ->count();
    }

    /**
     * Starts a provider check. The call itself runs in a queued job
     * (inline with the sync queue in local development).
     *
     * @param  'member'|'admin'|'auto_retry'|'admin_direct'  $trigger
     *
     * @throws IdentityActionRefused
     */
    public function request(User $user, VerificationService $service, string $trigger = 'member', ?User $actor = null): IdentityVerification
    {
        $direct = $trigger === 'admin_direct';
        if ($direct) {
            if (! $actor?->isActive() || ! $actor->can('identity.retry') || ! $actor->can('identity.view')) {
                throw new AuthorizationException;
            }
            if (! $this->adminProvider($service)) {
                throw new IdentityActionRefused('provider_unavailable');
            }
        }
        $manual = ! $direct && ! $this->directLookupEnabled();
        $requestKey = $direct ? 'direct:'.bin2hex(random_bytes(12)) : null;
        $verification = DB::transaction(function () use ($user, $service, $trigger, $manual, $actor, $direct, $requestKey) {
            if ($direct) {
                $user = User::lockForUpdate()->findOrFail($user->id);
            }
            $verification = IdentityVerification::where(['user_id' => $user->id, 'service' => $service->value])->lockForUpdate()->first()
                ?? IdentityVerification::create(['user_id' => $user->id, 'service' => $service->value]);

            if ($verification->status === VerificationStatus::Verified) {
                throw new IdentityActionRefused('already_verified');
            }
            $busy = $verification->awaitingReview() ? ! $direct : ! $this->isStuck($verification);
            if ($verification->status === VerificationStatus::Pending && $busy) {
                throw new IdentityActionRefused('in_progress');
            }
            if ($service === VerificationService::B && ! $this->isVerified($user, VerificationService::A)) {
                throw new IdentityActionRefused('requires_a');
            }

            $subject = $this->subject($user, $service);
            if ($subject === null) {
                throw new IdentityActionRefused('missing_data');
            }

            if ($trigger === 'member' && $this->memberAttemptsToday($user, $service) >= (int) setting('identity.max_member_attempts_per_day')) {
                throw new IdentityActionRefused('daily_limit');
            }

            $verification->forceFill([
                'status' => VerificationStatus::Pending,
                'provider' => $manual ? 'manual' : null,
                'provider_reference' => null,
                'result_code' => $manual ? 'manual_pending' : $requestKey,
                'checked_at' => null,
                'overridden_by' => null,
                'override_reason' => null,
                'subject_hash' => $subject['hash'],
                'next_retry_at' => null,
                'auto_retries' => $trigger === 'auto_retry' ? $verification->auto_retries : 0,
            ])->save();

            if ($manual) {
                $this->recordManualAttempt($verification, $trigger, $actor?->id);
            } elseif ($direct) {
                $this->audit->log('identity.lookup_requested', $user, ['service' => $service->value], $actor);
            }

            return $verification;
        });

        if ($trigger === 'admin') {
            $this->audit->log('identity.retry_requested', $user, ['service' => $service->value], $actor);
        }

        if (! $manual) {
            RunIdentityVerification::dispatch($verification->id, $trigger, $actor?->id, $requestKey)->afterCommit();
        }

        return $verification->refresh();
    }

    /** Job body: calls the provider and applies the result. Safe to run more than once. */
    public function process(int $verificationId, string $trigger, ?int $actorId = null, ?string $requestKey = null): void
    {
        $lock = Cache::lock("identity-verification:{$verificationId}", 120);
        if (! $lock->get()) {
            return; // another worker is already processing this verification
        }

        try {
            $this->processLocked($verificationId, $trigger, $actorId, $requestKey);
        } finally {
            $lock->release();
        }
    }

    /** Admin: run a failed or errored check again (does not count toward the member's daily limit). */
    public function retry(IdentityVerification $verification, User $actor): IdentityVerification
    {
        $this->authorize($actor, 'identity.retry');

        if (! in_array($verification->status, [VerificationStatus::Error, VerificationStatus::Failed], true)) {
            throw new IdentityActionRefused('not_retryable');
        }

        return $this->request($verification->user, $verification->service, 'admin', $actor);
    }

    private function recordManualAttempt(IdentityVerification $row, string $trigger, ?int $actorId): void
    {
        IdentityVerificationAttempt::create([
            'identity_verification_id' => $row->id, 'user_id' => $row->user_id,
            'service' => $row->service->value, 'trigger' => $trigger, 'actor_id' => $actorId,
            'provider' => 'manual', 'outcome' => $row->status->value, 'result_code' => $row->result_code,
        ]);
    }

    /** A pending manual review must refer to the exact submission opened by the reviewer. */
    public function override(User $user, VerificationService $service, User $actor, string $reason, ?int $submission = null, bool $approve = true): IdentityVerification
    {
        $this->authorize($actor, 'identity.override');
        $reason = $this->reason($reason);

        $status = $approve ? VerificationStatus::Verified : VerificationStatus::Failed;
        $verification = DB::transaction(function () use ($user, $service, $actor, $reason, $submission, $status, $approve) {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $verification = IdentityVerification::where(['user_id' => $user->id, 'service' => $service->value])->lockForUpdate()->first()
                ?? IdentityVerification::create(['user_id' => $user->id, 'service' => $service->value]);

            if ($verification->status === VerificationStatus::Verified) {
                throw new IdentityActionRefused('already_verified');
            }
            if ($service === VerificationService::B && ! $this->isVerified($user, VerificationService::A)) {
                throw new IdentityActionRefused('requires_a');
            }
            if ($verification->status === VerificationStatus::Pending && ! $verification->awaitingReview()) {
                throw new IdentityActionRefused('in_progress');
            }
            if ($submission !== null || $verification->awaitingReview()) {
                if (! $verification->awaitingReview() || ! $submission || $verification->attemptLog()->value('id') !== $submission) {
                    throw new IdentityActionRefused('stale_review');
                }
            }
            // Duplicate prevention depends on the national ID being on file.
            $subject = $this->subject($user, $service);
            if ($subject === null) {
                throw new IdentityActionRefused('missing_data');
            }

            if ($submission && ! hash_equals((string) $verification->subject_hash, $subject['hash'])) {
                throw new IdentityActionRefused('stale_review');
            }

            $verification->forceFill([
                'status' => $status,
                'subject_hash' => $subject['hash'],
                'provider' => 'manual',
                'provider_reference' => null,
                'result_code' => $approve ? 'admin_override' : 'admin_rejected',
                'verified_at' => $approve ? now() : null,
                'checked_at' => now(),
                'next_retry_at' => null,
                'overridden_by' => $actor->id,
                'override_reason' => $reason,
            ])->save();
            $this->recordManualAttempt($verification, 'admin', $actor->id);
            $this->audit->log($approve ? 'identity.overridden' : 'identity.rejected', $user, [
                'service' => $service->value, 'outcome' => $status->value, 'submission' => $submission,
            ], $actor);

            return $verification;
        });

        $user->notify(new IdentityVerificationResult($service, $status));
        if ($approve && $submission && $service === VerificationService::A && ! $this->directLookupEnabled()) {
            try {
                $this->request($user, VerificationService::B, 'admin', $actor);
            } catch (IdentityActionRefused) {
                // Existing or incomplete second step remains visible on the identity page.
            }
        }
        if ($approve && $this->isFullyVerified($user)) {
            IdentityFullyVerified::dispatch($user);
        }

        return $verification;
    }

    /** Admin: clear both services so the member can correct locked identity data. */
    public function reset(User $user, User $actor, string $reason): void
    {
        $this->authorize($actor, 'identity.override');
        $reason = $this->reason($reason);

        $this->clear($user);
        $this->audit->log('identity.reset', $user, ['reason' => $reason], $actor);
    }

    /**
     * Called by the Members module when identity data changes before Service A is
     * verified (national ID, birth date, names): earlier results no longer apply.
     */
    public function invalidate(User $user): void
    {
        $this->clear($user);
    }

    /** Scheduler: re-queue temporary errors whose backoff has elapsed, and stuck pending checks. */
    public function retryDue(): int
    {
        $count = 0;

        $due = IdentityVerification::where('status', VerificationStatus::Error->value)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->orderBy('next_retry_at')
            ->limit(100)
            ->get();

        foreach ($due as $verification) {
            // Atomic claim so two schedulers never queue the same retry.
            $claimed = IdentityVerification::whereKey($verification->id)
                ->where('status', VerificationStatus::Error->value)
                ->update([
                    'status' => VerificationStatus::Pending->value,
                    'auto_retries' => $verification->auto_retries + 1,
                    'next_retry_at' => null,
                    'updated_at' => now(),
                ]);

            if ($claimed === 1) {
                RunIdentityVerification::dispatch($verification->id, 'auto_retry');
                $count++;
            }
        }

        // Never repeat a one-off admin lookup automatically after a worker timeout.
        IdentityVerification::where('status', VerificationStatus::Pending->value)
            ->where('result_code', 'like', 'direct:%')
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->update(['status' => VerificationStatus::Error->value, 'result_code' => 'lookup_timeout', 'next_retry_at' => null]);

        $stuck = IdentityVerification::where('status', VerificationStatus::Pending->value)
            ->where(fn ($q) => $q->whereNull('result_code')->orWhere(fn ($codes) => $codes
                ->where('result_code', '!=', 'manual_pending')->where('result_code', 'not like', 'direct:%')))
            ->where('updated_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->limit(100)
            ->pluck('id');

        foreach ($stuck as $id) {
            IdentityVerification::whereKey($id)->update(['updated_at' => now()]);
            RunIdentityVerification::dispatch($id, 'auto_retry');
            $count++;
        }

        return $count;
    }

    private function processLocked(int $verificationId, string $trigger, ?int $actorId, ?string $requestKey): void
    {
        $verification = IdentityVerification::with('user')->find($verificationId);

        if ($verification === null || $verification->status !== VerificationStatus::Pending || $verification->awaitingReview()) {
            return;
        }

        $direct = $trigger === 'admin_direct';
        if ($direct && (! $requestKey || $verification->result_code !== $requestKey)) {
            return;
        }
        if (! $direct && str_starts_with((string) $verification->result_code, 'direct:')) {
            return;
        }
        $user = $verification->user;
        $subject = $this->subject($user, $verification->service);

        if ($subject === null || ! hash_equals((string) $verification->subject_hash, $subject['hash'])) {
            // The member changed their data after requesting: the request is void.
            $verification->forceFill(['status' => VerificationStatus::Unverified])->save();

            return;
        }

        $reviewer = $direct && $actorId ? User::find($actorId) : null;
        $allowed = $direct
            ? $reviewer?->isActive() && $reviewer->can('identity.retry') && $reviewer->can('identity.view') && $this->adminProvider($verification->service)
            : $this->directLookupEnabled();
        if (! $allowed) {
            DB::transaction(function () use ($verification, $trigger, $actorId) {
                $row = IdentityVerification::whereKey($verification->id)->lockForUpdate()->first();
                if ($row?->status === VerificationStatus::Pending && $row->result_code === $verification->result_code && $row->subject_hash === $verification->subject_hash) {
                    $row->forceFill(['provider' => 'manual', 'provider_reference' => null, 'result_code' => 'manual_pending', 'checked_at' => null])->save();
                    $this->recordManualAttempt($row, $trigger, $actorId);
                }
            });

            return;
        }

        $provider = app($verification->service === VerificationService::A ? NationalIdentityVerifier::class : MobileOwnershipVerifier::class);
        $started = hrtime(true);

        try {
            $result = $verification->service === VerificationService::A
                ? $provider->verify($subject['national_id'], $subject['birth_date'])
                : $provider->verify($subject['national_id'], $subject['mobile']);
        } catch (Throwable $e) {
            // Adapters should not throw; log only the class, never the message (may echo input).
            Log::warning('Identity provider threw an exception.', ['service' => $verification->service->value, 'exception' => $e::class]);
            $result = ProviderResult::error('exception');
        }

        $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);
        [$status, $code] = $this->interpret($verification->service, $result, $user);

        $applied = DB::transaction(function () use ($verification, $status, $code, $result, $provider, $durationMs, $trigger, $actorId) {
            $fresh = IdentityVerification::whereKey($verification->id)->lockForUpdate()->first();

            if ($fresh === null || $fresh->status !== VerificationStatus::Pending || $fresh->result_code !== $verification->result_code || $fresh->subject_hash !== $verification->subject_hash) {
                return false; // reset or changed while the provider was answering
            }

            $fresh->forceFill([
                'status' => $status,
                'provider' => $provider->name(),
                'provider_reference' => $result->reference,
                'result_code' => $code,
                'attempts' => $fresh->attempts + 1,
                'checked_at' => now(),
                'verified_at' => $status === VerificationStatus::Verified ? now() : null,
                'next_retry_at' => $status === VerificationStatus::Error && $trigger !== 'admin_direct' ? $this->nextRetryAt($fresh->auto_retries) : null,
            ])->save();

            IdentityVerificationAttempt::create([
                'identity_verification_id' => $fresh->id,
                'user_id' => $fresh->user_id,
                'service' => $fresh->service->value,
                'trigger' => $trigger,
                'outcome' => $status->value,
                'result_code' => $code,
                'provider' => $provider->name(),
                'provider_reference' => $result->reference,
                'duration_ms' => $durationMs,
                'actor_id' => $actorId,
            ]);

            return true;
        });

        if (! $applied) {
            return;
        }

        if ($status === VerificationStatus::Verified || $status === VerificationStatus::Failed) {
            $user->notify(new IdentityVerificationResult($verification->service, $status));
        }

        if ($status === VerificationStatus::Verified && $this->isFullyVerified($user)) {
            IdentityFullyVerified::dispatch($user);
        }

        // Service A verified: continue straight to Service B for the member.
        if (! $direct && $status === VerificationStatus::Verified && $verification->service === VerificationService::A) {
            try {
                $this->request($user, VerificationService::B, $trigger, $actorId ? User::find($actorId) : null);
            } catch (IdentityActionRefused) {
                // B already verified, in progress or over the daily limit: the member starts it later.
            }
        }
    }

    /** @return array{0: VerificationStatus, 1: ?string} */
    private function interpret(VerificationService $service, ProviderResult $result, User $user): array
    {
        if ($result->outcome === ProviderOutcome::Error) {
            return [VerificationStatus::Error, $result->code ?? 'error'];
        }

        if ($service === VerificationService::B) {
            return $result->outcome === ProviderOutcome::Match
                ? [VerificationStatus::Verified, null]
                : [VerificationStatus::Failed, $result->code ?? 'mobile_mismatch'];
        }

        if ($result->outcome !== ProviderOutcome::Match) {
            return [VerificationStatus::Failed, $result->code ?? 'not_found'];
        }

        if ($result->returnedNames() && (
            PersianText::comparisonKey($result->firstName) !== PersianText::comparisonKey($user->first_name)
            || PersianText::comparisonKey($result->lastName) !== PersianText::comparisonKey($user->last_name)
        )) {
            return [VerificationStatus::Failed, 'name_mismatch'];
        }

        return [VerificationStatus::Verified, null];
    }

    /**
     * The data a service checks, plus its keyed hash. Null when incomplete.
     *
     * @return array{hash: string, national_id: string, birth_date?: CarbonImmutable, mobile?: string}|null
     */
    private function subject(User $user, VerificationService $service): ?array
    {
        $profile = MemberProfile::where('user_id', $user->id)->first();
        $nationalId = $profile?->national_id;

        if ($nationalId === null) {
            return null;
        }

        if ($service === VerificationService::B) {
            return [
                'hash' => KeyedHash::make('identity-b', $nationalId.'|'.$user->mobile),
                'national_id' => $nationalId,
                'mobile' => $user->mobile,
            ];
        }

        if ($profile->birth_date === null || blank($user->first_name) || blank($user->last_name)) {
            return null;
        }

        return [
            'hash' => KeyedHash::make('identity-a', implode('|', [
                $nationalId,
                $profile->birth_date->format('Y-m-d'),
                PersianText::comparisonKey($user->first_name),
                PersianText::comparisonKey($user->last_name),
            ])),
            'national_id' => $nationalId,
            'birth_date' => $profile->birth_date,
        ];
    }

    private function clear(User $user): void
    {
        IdentityVerification::where('user_id', $user->id)->update([
            'status' => VerificationStatus::Unverified->value,
            'subject_hash' => null,
            'verified_at' => null,
            'next_retry_at' => null,
            'result_code' => null,
            'auto_retries' => 0,
            'overridden_by' => null,
            'override_reason' => null,
            'updated_at' => now(),
        ]);
    }

    private function isStuck(IdentityVerification $verification): bool
    {
        return $verification->updated_at !== null && $verification->updated_at->lt(now()->subMinutes(self::STUCK_AFTER_MINUTES));
    }

    /** Exponential backoff: base, 2×base, 4×base … until identity.auto_retry_max is used up. */
    private function nextRetryAt(int $autoRetries): ?Carbon
    {
        if ($autoRetries >= (int) setting('identity.auto_retry_max')) {
            return null; // manual retry only (member or admin)
        }

        return now()->addMinutes((int) setting('identity.auto_retry_base_minutes') * (2 ** $autoRetries));
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw new AuthorizationException;
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('A reason of 5 to 500 characters is required.');
        }

        return $reason;
    }
}
