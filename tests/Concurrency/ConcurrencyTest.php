<?php

namespace Tests\Concurrency;

use App\Models\User;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Membership\Enums\LotKind;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Wallet\Enums\PaymentStatus;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Gateways\FakeGateway;
use App\Modules\Wallet\Models\WalletTransaction;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real races (spec §22 "concurrent credit spending", payment idempotency): each contender
 * is a separate PHP process with its own database connection, all released at the same
 * instant. Needs MySQL (row locks) and committed data, so it is its own suite:
 *
 *     php artisan test --testsuite=Concurrency
 *
 * Rows written here are committed; the suite's migrate:fresh starts each run clean.
 */
class ConcurrencyTest extends TestCase
{
    use \Tests\Feature\Counseling\BuildsCounseling;

    /** No wrapping transaction: the worker processes must see the data. */
    protected array $connectionsToTransact = [];

    private const WORKERS = 8;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concurrency tests need MySQL row locks.');
        }
        // Payment locks and the pretend bank live in the cache: share it with the workers.
        config(['cache.default' => 'database']);
    }

    /**
     * Starts one worker per argument set, releases them together and returns their results.
     *
     * @param  list<array<string, mixed>>  $argSets
     * @return list<array{ok: bool, result?: mixed, error?: string}>
     */
    private function race(string $action, array $argSets): array
    {
        $env = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => config('database.connections.mysql.database'),
            'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array',
            'SMS_DRIVER' => 'fake', 'PAYMENT_DRIVER' => 'fake', 'IDENTITY_A_DRIVER' => 'fake', 'IDENTITY_B_DRIVER' => 'fake',
        ];
        $startAt = sprintf('%.6F', microtime(true) + 2.5);   // time for every process to boot first
        $processes = [];
        foreach ($argSets as $args) {
            $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $action, json_encode($args), $startAt], base_path(), $env, null, 60);
            $process->start();
            $processes[] = $process;
        }

        return array_map(function (Process $p) {
            $p->wait();
            $line = trim((string) collect(explode("\n", trim($p->getOutput())))->last());
            $this->assertJson($line, 'Worker output: '.$p->getOutput().$p->getErrorOutput());

            return json_decode($line, true);
        }, $processes);
    }

    private function ready(array $attributes = [], string $gender = 'female'): User
    {
        $user = $this->completeMember($attributes, $gender);
        $this->verifyIdentity($user);
        app(MembershipService::class)->extend($user->id, 60, 'admin', 'test', $user->id);

        return $user;
    }

    public function test_credential_replacement_cannot_inherit_or_erase_a_review(): void
    {
        $center = $this->approvedCenter();
        $owner = $this->ownerOf($center);
        $admin = $this->staff('super_admin');
        $type = \App\Modules\Counseling\Models\CounselingDocumentType::for('center')->firstOrFail();
        $disk = \Illuminate\Support\Facades\Storage::fake('counseling');
        $file = app(\App\Modules\Counseling\Services\CounselingDocuments::class)
            ->upload($center, null, $type, $this->pdf(), $owner);
        $args = ['center' => $center->id, 'type' => $type->id, 'file' => $file->id, 'root' => $disk->path('')];
        [$review, $replace] = $this->race('credential', [
            $args + ['user' => $admin->id, 'review' => true],
            $args + ['user' => $owner->id, 'review' => false],
        ]);
        $this->assertTrue($replace['ok']);
        $replacement = $center->documents()->findOrFail($replace['result']);
        $this->assertSame('pending', $replacement->status->value);
        $this->assertNull($replacement->reviewed_by);
        $disk->assertExists($replacement->path);
        if ($review['ok']) {
            $this->assertSame('accepted', $file->refresh()->status->value);
            $disk->assertExists($file->path);
        } else {
            $this->assertSame('ModelNotFoundException', $review['error']);
            $this->assertNull($file->fresh());
            $disk->assertMissing($file->path);
        }
    }

    public function test_only_one_booking_wins_across_methods(): void
    {
        $person = $this->bookableCounselor($this->approvedCenter());
        $start = now()->addDays(3)->setTime(10, 0)->toDateTimeString();
        $attempts = array_map(fn ($i) => [
            'user' => $this->member()->id, 'counselor' => $person->id,
            'method' => $i % 2 ? 'online' : 'in_person', 'start' => $start,
        ], range(1, self::WORKERS));
        $results = collect($this->race('counseling-book', $attempts));
        $this->assertCount(1, $results->where('ok', true));
        $this->assertCount(self::WORKERS - 1, $results->where('error', 'InvalidArgumentException')->where('message', 'slot'));
        $this->assertSame(1, DB::table('counseling_appointments')->where('counselor_id', $person->id)->count());
    }

    public function test_concurrent_spending_never_overdraws_credits(): void
    {
        $user = $this->ready();
        $ledger = app(CreditLedger::class);
        $before = $ledger->available($user->id);
        $ledger->grant($user->id, LotKind::Admin, 3, now()->addDays(30), 'conc:grant:'.$user->id);
        $this->assertSame($before + 3, $ledger->available($user->id));

        $attempts = $before + 3 + 5;   // five more spenders than credits
        $results = $this->race('credit-debit', array_map(fn ($i) => ['user' => $user->id, 'key' => "conc:debit:{$user->id}:{$i}", 'ref' => $i], range(1, $attempts)));

        $this->assertSame($before + 3, collect($results)->where('ok', true)->count(), json_encode($results));
        $this->assertSame(5, collect($results)->where('error', 'InsufficientCredits')->count(), json_encode($results));
        $this->assertSame(0, $ledger->available($user->id));
        $this->assertSame(0, (int) DB::table('credit_lots')->where('remaining', '<', 0)->count());
        $this->assertSame($before + 3, CreditTransaction::where('idempotency_key', 'like', "conc:debit:{$user->id}:%")->count());
    }

    public function test_the_same_debit_key_is_charged_once_under_contention(): void
    {
        $user = $this->ready();
        $ledger = app(CreditLedger::class);
        $ledger->grant($user->id, LotKind::Admin, 5, now()->addDays(30), 'conc:grant2:'.$user->id);
        $before = $ledger->available($user->id);

        $results = $this->race('credit-debit', array_fill(0, self::WORKERS, ['user' => $user->id, 'key' => "conc:same:{$user->id}", 'ref' => 1]));

        $this->assertCount(self::WORKERS, collect($results)->where('ok', true));
        $this->assertCount(1, collect($results)->pluck('result')->unique(), 'Every contender gets the same ledger row.');
        $this->assertSame($before - 1, $ledger->available($user->id));
    }

    public function test_simultaneous_identical_requests_create_one_request_and_one_charge(): void
    {
        $sender = $this->ready([], 'male');
        $recipient = $this->ready([], 'female');
        $ledger = app(CreditLedger::class);
        $ledger->grant($sender->id, LotKind::Admin, 5, now()->addDays(30), 'conc:grant3:'.$sender->id);
        $before = $ledger->available($sender->id);

        $results = $this->race('intro-send', array_fill(0, self::WORKERS, ['sender' => $sender->id, 'recipient' => $recipient->id]));

        $ok = collect($results)->where('ok', true);
        $this->assertGreaterThanOrEqual(1, $ok->count(), json_encode($results));
        $this->assertCount(1, $ok->pluck('result')->unique(), 'Successful contenders all report the same request.');
        $this->assertSame(1, IntroductionRequest::where(['sender_id' => $sender->id, 'recipient_id' => $recipient->id])->count());
        $this->assertSame($before - 1, $ledger->available($sender->id));
        collect($results)->where('ok', false)->each(fn ($r) => $this->assertContains($r['error'], ['refused:active_exists', 'refused:pending_limit'], json_encode($r)));
    }

    public function test_concurrent_wallet_spending_never_goes_negative(): void
    {
        $user = $this->ready();
        $wallet = app(WalletLedger::class);
        $wallet->credit($user->id, 100_000, WalletTxType::Adjust, 'conc:fund:'.$user->id);

        $results = $this->race('wallet-debit', array_map(fn ($i) => ['user' => $user->id, 'amount' => 30_000, 'key' => "conc:spend:{$user->id}:{$i}"], range(1, self::WORKERS)));

        $this->assertSame(3, collect($results)->where('ok', true)->count(), json_encode($results));
        $this->assertSame(self::WORKERS - 3, collect($results)->where('error', 'InsufficientFunds')->count(), json_encode($results));
        $this->assertSame(10_000, $wallet->balance($user->id));
        $this->assertSame(10_000, (int) WalletTransaction::whereHas('wallet', fn ($q) => $q->where('user_id', $user->id))->sum('amount'));
    }

    public function test_parallel_payment_callbacks_credit_the_wallet_once(): void
    {
        $user = $this->ready();
        $payment = app(PaymentService::class)->start($user, 'deposit', 5_000_000)['payment'];
        FakeGateway::settle($payment->authority, paid: true);

        $results = $this->race('payment-callback', array_fill(0, self::WORKERS, ['authority' => $payment->authority]));

        $this->assertCount(self::WORKERS, collect($results)->where('ok', true), json_encode($results));
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(5_000_000, app(WalletLedger::class)->balance($user->id));
        $this->assertSame(1, WalletTransaction::where('idempotency_key', "payment:{$payment->uuid}")->count());
    }
}
