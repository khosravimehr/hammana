<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Models\SmsMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

/**
 * Delivers one SMS. The payload (which may contain an OTP) is encrypted in the jobs table.
 * Retryable provider failures are retried with backoff; permanent failures are recorded.
 */
class SendSmsJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /**
     * @param  list<string>  $tokens
     */
    public function __construct(
        public readonly int $smsMessageId,
        public readonly string $mobile,
        public readonly string $template,
        public readonly array $tokens,
        public readonly string $text,
        public readonly bool $useProviderTemplate,
    ) {}

    public function handle(SmsGateway $gateway): void
    {
        $message = SmsMessage::find($this->smsMessageId);

        if ($message === null || $message->status === SmsMessage::STATUS_SENT) {
            return;
        }

        $result = $this->useProviderTemplate
            ? $gateway->sendTemplate($this->mobile, $this->template, $this->tokens, $this->text)
            : $gateway->send($this->mobile, $this->text);

        $message->attempts++;

        if ($result->successful) {
            $message->fill(['status' => SmsMessage::STATUS_SENT, 'provider_message_id' => $result->providerMessageId, 'sent_at' => now(), 'error_code' => null])->save();

            return;
        }

        $message->error_code = $result->errorCode;

        $onRealQueue = $this->job !== null && $this->job->getConnectionName() !== 'sync';

        if ($result->retryable && $onRealQueue && $this->attempts() < $this->tries) {
            $message->save();
            // Rethrow so the queue applies the backoff. The exception text carries no SMS data.
            throw new RuntimeException("SMS {$this->smsMessageId} temporarily failed: {$result->errorCode}");
        }

        $message->status = SmsMessage::STATUS_FAILED;
        $message->save();
    }

    public function failed(): void
    {
        SmsMessage::whereKey($this->smsMessageId)->where('status', SmsMessage::STATUS_QUEUED)
            ->update(['status' => SmsMessage::STATUS_FAILED]);
    }
}
