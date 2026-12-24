<?php

namespace App\Modules\Wallet\Services;

use App\Models\User;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Models\WalletTransaction;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Controlled staff money operations (payments.refund), always with a reason and audit.
 * There is no self-service cash-out (ARCHITECTURE §8.10): a bank refund is paid outside
 * the system and recorded here as a withdrawal.
 */
class WalletAdminService
{
    public function __construct(private readonly WalletLedger $wallet, private readonly AuditLogger $audit) {}

    public function recordWithdrawal(User $member, int $amountRial, string $note, User $actor): WalletTransaction
    {
        $this->authorize($actor);
        $note = $this->note($note);

        $tx = $this->wallet->debit($member->id, $amountRial, WalletTxType::Withdrawal, 'withdrawal:'.$actor->id.':'.bin2hex(random_bytes(8)), null, null, $actor, $note);
        $this->audit->log('wallet.withdrawal', $member, ['amount_rial' => $amountRial, 'note' => $note], $actor);

        return $tx;
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('payments.refund')) {
            throw new AuthorizationException;
        }
    }

    private function note(string $note): string
    {
        $note = trim($note);
        if (mb_strlen($note) < 5 || mb_strlen($note) > 500) {
            throw new InvalidArgumentException('note');
        }

        return $note;
    }
}
