<?php

namespace App\Modules\Membership\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\OtpPurpose;
use App\Modules\Accounts\Services\OtpService;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Enums\TransactionType;
use App\Modules\Membership\Exceptions\InsufficientCredits;
use App\Modules\Membership\Models\CreditAccount;
use App\Modules\Membership\Models\CreditLot;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Support\Audit\AuditLogger;
use App\Support\Iran\Mobile;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Introduction credit ledger.
 * - Every change is an immutable credit_transactions row with a unique idempotency key;
 *   repeating an operation with the same key returns the original row (no double effect).
 * - Credits live in lots (trial, paid, referral, admin, refund) with their own expiry;
 *   spending takes the soonest-expiring lot first.
 * - The account row is locked (SELECT … FOR UPDATE) for every write; callers that touch
 *   two accounts lock them with lockAccounts(), which always locks in ascending user id.
 * - credit_accounts.balance caches the spendable total and is recomputed on each write.
 */
class CreditLedger
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function account(int $userId): CreditAccount
    {
        DB::table('credit_accounts')->insertOrIgnore(['user_id' => $userId, 'balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return CreditAccount::where('user_id', $userId)->firstOrFail();
    }

    /** Spendable credits right now (lots not yet expired). */
    public function available(int $userId): int
    {
        return (int) CreditLot::query()
            ->join('credit_accounts as a', 'a.id', '=', 'credit_lots.credit_account_id')
            ->where('a.user_id', $userId)
            ->where('credit_lots.remaining', '>', 0)
            ->where(fn ($q) => $q->whereNull('credit_lots.expires_at')->orWhere('credit_lots.expires_at', '>', now()))
            ->sum('credit_lots.remaining');
    }

    /**
     * Locks the accounts of the given users in ascending user id (deadlock-free).
     * Must be called inside a database transaction.
     *
     * @param  list<int>  $userIds
     * @return array<int, CreditAccount> keyed by user id
     */
    public function lockAccounts(array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));
        sort($userIds);

        $locked = [];
        foreach ($userIds as $id) {
            // Lock first, create only when missing (see WalletLedger::lock: avoids a lock-upgrade deadlock).
            $account = CreditAccount::where('user_id', $id)->lockForUpdate()->first();
            if ($account === null) {
                $this->account($id);
                $account = CreditAccount::where('user_id', $id)->lockForUpdate()->firstOrFail();
            }
            $locked[$id] = $account;
        }

        return $locked;
    }

    public function grant(int $userId, LotKind $kind, int $amount, ?DateTimeInterface $expiresAt, string $key, ?User $actor = null, ?string $note = null, ?string $sourceType = null, ?int $sourceId = null): CreditTransaction
    {
        if ($amount < 1) {
            throw new InvalidArgumentException('Grant amount must be positive.');
        }

        return DB::transaction(function () use ($userId, $kind, $amount, $expiresAt, $key, $actor, $note, $sourceType, $sourceId) {
            $account = $this->lockAccounts([$userId])[$userId];
            if ($existing = $this->existing($key)) {
                return $existing;
            }

            $lot = CreditLot::create([
                'credit_account_id' => $account->id, 'kind' => $kind, 'amount' => $amount, 'remaining' => $amount,
                'expires_at' => $expiresAt, 'source_type' => $sourceType, 'source_id' => $sourceId,
            ]);

            return $this->record($account, $lot, TransactionType::Grant, $amount, $key, $sourceType, $sourceId, $actor, $note);
        }, 3);
    }

    /**
     * Spends one credit for a reference (e.g. an introduction request).
     *
     * @throws InsufficientCredits
     */
    public function debit(int $userId, string $key, string $referenceType, int $referenceId, ?User $actor = null): CreditTransaction
    {
        return DB::transaction(function () use ($userId, $key, $referenceType, $referenceId, $actor) {
            $account = $this->lockAccounts([$userId])[$userId];
            if ($existing = $this->existing($key)) {
                return $existing;
            }

            $lot = $this->spendableLots($account)->first() ?? throw new InsufficientCredits;
            $lot->decrement('remaining');

            return $this->record($account, $lot, TransactionType::Debit, -1, $key, $referenceType, $referenceId, $actor);
        }, 3);
    }

    /**
     * Returns the credit of a debit to its lot (or to a new refund lot when the
     * original lot has expired meanwhile). Idempotent per key.
     */
    public function refund(CreditTransaction $debit, string $key, ?User $actor = null, ?string $note = null): CreditTransaction
    {
        if ($debit->type !== TransactionType::Debit) {
            throw new InvalidArgumentException('Only debits can be refunded.');
        }

        return DB::transaction(function () use ($debit, $key, $actor, $note) {
            $account = CreditAccount::whereKey($debit->credit_account_id)->firstOrFail();
            $account = $this->lockAccounts([$account->user_id])[$account->user_id];
            if ($existing = $this->existing($key)) {
                return $existing;
            }

            $lot = CreditLot::whereKey($debit->credit_lot_id)->lockForUpdate()->first();
            if ($lot !== null && ! $lot->isExpired()) {
                $lot->increment('remaining');
            } else {
                $lot = CreditLot::create([
                    'credit_account_id' => $account->id, 'kind' => LotKind::Refund, 'amount' => 1, 'remaining' => 1,
                    'expires_at' => now()->addDays((int) setting('membership.refund_validity_days')),
                    'source_type' => 'credit_transaction', 'source_id' => $debit->id,
                ]);
            }

            return $this->record($account, $lot, TransactionType::Refund, 1, $key, $debit->reference_type, $debit->reference_id, $actor, $note);
        }, 3);
    }

    /** Bind the sender's SMS authorization to one recipient, amount and request. */
    public function requestTransfer(string $mobile, int $amount): array
    {
        $sender = $this->transferSender($mobile, $amount);
        if ($amount > $this->available($sender->id)) {
            throw new InsufficientCredits;
        }

        // Never reveal membership or the recipient's identity before confirmation.
        $recipientId = User::where('mobile', $mobile)->value('id');
        $nonce = bin2hex(random_bytes(16));
        $otpId = app(OtpService::class)->issue($sender->mobile, OtpPurpose::CreditTransfer, request()->ip(),
            userId: $sender->id, context: "{$sender->id}:{$recipientId}:{$mobile}:{$amount}:{$nonce}",
            details: ['amount' => $amount, 'last4' => substr($mobile, -4)]);

        return compact('nonce', 'otpId', 'mobile', 'amount');
    }

    private function transferSender(string $mobile, int $amount): User
    {
        $sender = Auth::user();
        if (! $sender?->isActive() || ! $sender->isMember() || ! $sender->mobile_verified_at) {
            throw new AuthorizationException;
        }
        if (Mobile::normalize($mobile) !== $mobile || $sender->mobile === $mobile || $amount < 1 || $amount > 2147483647) {
            throw new InvalidArgumentException('Invalid transfer.');
        }

        return $sender;
    }

    public function transfer(string $mobile, int $amount, string $nonce, #[\SensitiveParameter] string $code): void
    {
        $sender = $this->transferSender($mobile, $amount);
        $recipientId = User::where('mobile', $mobile)->value('id');
        $context = "{$sender->id}:{$recipientId}:{$mobile}:{$amount}:{$nonce}";
        // Consume once outside the retryable ledger transaction so failures cannot restore guesses or codes.
        if (! app(OtpService::class)->verify($sender->mobile, OtpPurpose::CreditTransfer, $code, $context)) {
            throw ValidationException::withMessages(['transferCode' => 'کد تأیید نادرست است یا اعتبار آن تمام شده است.']);
        }
        if (! $recipientId || $recipientId === $sender->id) {
            throw new InvalidArgumentException('Recipient unavailable.');
        }

        DB::transaction(function () use ($sender, $recipientId, $mobile, $amount, $nonce) {
            $ids = [$sender->id, $recipientId];
            $users = User::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $users->get($sender->id);
            $to = $users->get($recipientId);
            if (! $from?->isActive() || ! $to?->isActive() || $from->mobile !== $sender->mobile || $to->mobile !== $mobile
                || ! $from->mobile_verified_at || ! $to->mobile_verified_at) {
                throw new InvalidArgumentException('Recipient unavailable.');
            }

            $accounts = $this->lockAccounts($ids);
            if (! $from->isMember() || ! $to->isMember() || app(RelationshipService::class)->blockedEitherWay($from->id, $to->id)) {
                throw new InvalidArgumentException('Recipient unavailable.');
            }

            $source = $accounts[$from->id];
            $destination = $accounts[$to->id];
            $lots = $this->spendableLots($source);
            if ($lots->sum('remaining') < $amount) {
                throw new InsufficientCredits;
            }
            $left = $amount;
            foreach ($lots as $lot) {
                $take = min($left, $lot->remaining);
                $key = "transfer:{$nonce}:{$lot->id}";
                $lot->decrement('remaining', $take);
                $out = $this->record($source, $lot, TransactionType::TransferOut, -$take, $key.':out',
                    'credit_account', $destination->id, $from);
                $received = CreditLot::create([
                    'credit_account_id' => $destination->id, 'kind' => LotKind::Transfer,
                    'amount' => $take, 'remaining' => $take, 'expires_at' => $lot->expires_at,
                    'source_type' => 'credit_transaction', 'source_id' => $out->id,
                ]);
                $this->record($destination, $received, TransactionType::TransferIn, $take, $key.':in',
                    'credit_transaction', $out->id, $from);
                if (($left -= $take) === 0) {
                    break;
                }
            }
            $this->audit->log('credits.transferred', $to, ['amount' => $amount], $from);
            $from->notify(new MemberNotice('credit_transfer', fa_num($amount).' اعتبار معرفی از حساب شما منتقل شد.', route('credits')));
            $to->notify(new MemberNotice('credit_transfer', fa_num($amount).' اعتبار معرفی دریافت کردید.', route('credits')));
        }, 3);
    }

    /** Staff: grants credits (credits.adjust), audited. */
    public function adminGrant(User $member, int $amount, ?DateTimeInterface $expiresAt, string $note, User $actor): CreditTransaction
    {
        $this->authorize($actor);
        $tx = $this->grant($member->id, LotKind::Admin, $amount, $expiresAt, 'admin:grant:'.$actor->id.':'.bin2hex(random_bytes(8)), $actor, $note);
        $this->audit->log('credits.granted', $member, ['amount' => $amount, 'note' => $note], $actor);

        return $tx;
    }

    /** Staff: removes spendable credits (credits.adjust), audited. */
    public function adminDeduct(User $member, int $amount, string $note, User $actor): void
    {
        $this->authorize($actor);
        if ($amount < 1) {
            throw new InvalidArgumentException('Deduction must be positive.');
        }

        DB::transaction(function () use ($member, $amount, $note, $actor) {
            $account = $this->lockAccounts([$member->id])[$member->id];
            if ($this->available($member->id) < $amount) {
                throw new InsufficientCredits;
            }

            $key = 'admin:deduct:'.$actor->id.':'.bin2hex(random_bytes(8));
            $left = $amount;
            foreach ($this->spendableLots($account) as $i => $lot) {
                $take = min($left, $lot->remaining);
                $lot->decrement('remaining', $take);
                $this->record($account, $lot, TransactionType::Adjust, -$take, $key.':'.$i, null, null, $actor, $note);
                if (($left -= $take) === 0) {
                    break;
                }
            }
        }, 3);

        $this->audit->log('credits.deducted', $member, ['amount' => $amount, 'note' => $note], $actor);
    }

    /** Removes what is left of one lot (e.g. credits of a refunded purchase). Caller authorises. */
    public function removeLot(CreditLot $lot, ?User $actor, string $note): ?CreditTransaction
    {
        return DB::transaction(function () use ($lot, $actor, $note) {
            $account = CreditAccount::whereKey($lot->credit_account_id)->firstOrFail();
            $account = $this->lockAccounts([$account->user_id])[$account->user_id];
            $lot = CreditLot::whereKey($lot->id)->lockForUpdate()->firstOrFail();
            if ($lot->remaining === 0) {
                return null;
            }

            $amount = $lot->remaining;
            $lot->update(['remaining' => 0]);

            return $this->record($account, $lot, TransactionType::Adjust, -$amount, 'remove:lot:'.$lot->id, null, null, $actor, $note);
        }, 3);
    }

    /** Scheduler: writes off expired lots with an "expire" row each. */
    public function expireDue(): int
    {
        $count = 0;
        $lots = CreditLot::where('remaining', '>', 0)->whereNotNull('expires_at')->where('expires_at', '<=', now())->limit(500)->get();

        foreach ($lots as $lot) {
            DB::transaction(function () use ($lot, &$count) {
                $account = CreditAccount::whereKey($lot->credit_account_id)->firstOrFail();
                $account = $this->lockAccounts([$account->user_id])[$account->user_id];
                $lot = CreditLot::whereKey($lot->id)->lockForUpdate()->first();
                if ($lot === null || $lot->remaining === 0 || ! $lot->isExpired()) {
                    return;
                }

                $amount = $lot->remaining;
                $lot->update(['remaining' => 0]);
                $this->record($account, $lot, TransactionType::Expire, -$amount, 'expire:lot:'.$lot->id, null, null);
                $count++;
            });
        }

        return $count;
    }

    /** @return Collection<int, CreditLot> soonest-expiring first, non-expiring last */
    private function spendableLots(CreditAccount $account)
    {
        return CreditLot::where('credit_account_id', $account->id)
            ->where('remaining', '>', 0)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function existing(string $key): ?CreditTransaction
    {
        return CreditTransaction::where('idempotency_key', $key)->first();
    }

    private function record(CreditAccount $account, ?CreditLot $lot, TransactionType $type, int $amount, string $key, ?string $refType, ?int $refId, ?User $actor = null, ?string $note = null): CreditTransaction
    {
        $balance = $this->available($account->user_id);
        $account->forceFill(['balance' => $balance])->save();

        return CreditTransaction::create([
            'credit_account_id' => $account->id, 'credit_lot_id' => $lot?->id, 'type' => $type, 'amount' => $amount,
            'balance_after' => $balance, 'reference_type' => $refType, 'reference_id' => $refId,
            'idempotency_key' => $key, 'actor_id' => $actor?->id, 'note' => $note,
        ]);
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('credits.adjust')) {
            throw new AuthorizationException;
        }
    }
}
