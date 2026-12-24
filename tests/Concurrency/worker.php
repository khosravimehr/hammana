<?php

/*
| One contender in a ConcurrencyTest race: boots the app in its own PHP process, waits
| for the shared start time, performs one action and prints a JSON result line.
| Usage: php worker.php <action> '<json args>' <start-at unix float>
*/

use App\Models\User;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Wallet\Enums\WalletTxType;
use App\Modules\Wallet\Services\PaymentService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $json, $startAt] = $argv;
$args = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

try {
    $result = match ($action) {
        'credit-debit' => app(CreditLedger::class)->debit($args['user'], $args['key'], 'concurrency', $args['ref'])->id,
        'credential' => (function () use ($args) {
            $service = app(\App\Modules\Counseling\Services\CounselingDocuments::class);
            $user = User::findOrFail($args['user']);
            if ($args['review']) {
                $service->review(\App\Modules\Counseling\Models\CounselingDocument::findOrFail($args['file']),
                    \App\Modules\Counseling\Enums\DocumentStatus::Accepted, null, $user);

                return $args['file'];
            }
            config(['filesystems.disks.counseling.root' => $args['root']]);
            $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('replacement.pdf', "%PDF-1.4\n%%EOF\n");

            return $service->upload(\App\Modules\Counseling\Models\CounselingCenter::findOrFail($args['center']),
                null, \App\Modules\Counseling\Models\CounselingDocumentType::findOrFail($args['type']), $file, $user)->id;
        })(),
        'counseling-book' => app(\App\Modules\Counseling\Services\AppointmentService::class)->book(
            User::findOrFail($args['user']),
            \App\Modules\Counseling\Models\Counselor::findOrFail($args['counselor']),
            \App\Modules\Counseling\Enums\ConsultationMethod::from($args['method']),
            \Carbon\CarbonImmutable::parse($args['start']), null, null,
        )->id,
        'intro-send' => app(IntroductionService::class)->send(User::findOrFail($args['sender']), User::findOrFail($args['recipient']))['request']->id,
        'wallet-debit' => app(WalletLedger::class)->debit($args['user'], $args['amount'], WalletTxType::Purchase, $args['key'])->id,
        'payment-callback' => app(PaymentService::class)->handleCallback('fake', ['Authority' => $args['authority'], 'Status' => 'OK'])?->status->value,
    };
    echo json_encode(['ok' => true, 'result' => $result]), "\n";
} catch (IntroductionRefused $e) {
    echo json_encode(['ok' => false, 'error' => 'refused:'.$e->reason]), "\n";
} catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
    preg_match('/(?:into|update) [`"]?(\w+)/i', $e->getSql(), $table);
    echo json_encode(['ok' => false, 'error' => class_basename($e), 'table' => $table[1] ?? 'unknown']), "\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => class_basename($e), 'message' => $e instanceof InvalidArgumentException && $e->getMessage() === 'slot' ? 'slot' : null]), "\n";
}
