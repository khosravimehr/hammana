<?php

namespace App\Modules\Notifications\Sms;

use App\Modules\Notifications\Contracts\SmsGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Kavenegar REST adapter (https://kavenegar.com/rest.html).
 * - Free text:  POST {base}/{apiKey}/sms/send.json      receptor, sender, message
 * - Templates:  POST {base}/{apiKey}/verify/lookup.json receptor, template, token, token2, token3
 * Response: {"return": {"status": 200, "message": "..."}, "entries": [{"messageid": …}]}
 */
class KavenegarSmsGateway implements SmsGateway
{
    /** Kavenegar status codes that may succeed on retry (throttling / provider-side errors). */
    private const RETRYABLE_STATUSES = [418, 429, 500, 502, 503, 504];

    /**
     * @param  array<string, string>  $templates  hammana template key → Kavenegar template name
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly ?string $sender,
        private readonly string $baseUrl,
        private readonly array $templates,
        private readonly int $timeout = 10,
    ) {}

    public function name(): string
    {
        return 'kavenegar';
    }

    public function send(string $mobile, string $text): SmsResult
    {
        return $this->call('sms/send.json', array_filter([
            'receptor' => $mobile,
            'sender' => $this->sender,
            'message' => $text,
        ]));
    }

    public function sendTemplate(string $mobile, string $template, array $tokens, string $fallbackText): SmsResult
    {
        $providerTemplate = $this->templates[$template] ?? null;

        if ($providerTemplate === null) {
            return $this->send($mobile, $fallbackText);
        }

        $payload = ['receptor' => $mobile, 'template' => $providerTemplate];
        foreach (array_values($tokens) as $i => $token) {
            $payload[$i === 0 ? 'token' : 'token'.($i + 1)] = $token;
        }

        return $this->call('verify/lookup.json', $payload);
    }

    private function call(string $path, array $payload): SmsResult
    {
        try {
            $response = Http::asForm()->withoutRedirecting()
                ->acceptJson()
                ->timeout($this->timeout)
                ->post(rtrim($this->baseUrl, '/').'/'.$this->apiKey.'/'.$path, $payload);
        } catch (ConnectionException) {
            return SmsResult::retryable('connection');
        } catch (Throwable) {
            return SmsResult::retryable('transport');
        }

        return $this->interpret($response);
    }

    private function interpret(Response $response): SmsResult
    {
        $raw = $response->json('return.status');
        if ($response->successful() && ! is_int($raw) && ! (is_string($raw) && ctype_digit($raw))) {
            return SmsResult::retryable('kavenegar_malformed');
        }
        $status = (int) ($raw ?? $response->status());

        if ($status === 200 && $response->successful()) {
            $id = $response->json('entries.0.messageid');

            return SmsResult::sent($id !== null ? (string) $id : null);
        }

        $code = 'kavenegar_'.$status;

        return in_array($status, self::RETRYABLE_STATUSES, true) || $response->serverError()
            ? SmsResult::retryable($code)
            : SmsResult::failed($code);
    }
}
