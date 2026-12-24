<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Contracts\SmsGateway;
use App\Modules\Notifications\Jobs\SendSmsJob;
use App\Modules\Notifications\Models\SmsMessage;
use App\Support\Iran\Mobile;
use App\Support\KeyedHash;
use InvalidArgumentException;

/**
 * Renders a hammana SMS template, records it in sms_messages (without the body for
 * sensitive templates) and queues delivery. Templates: config('zaryab-sms.templates').
 */
class SmsService
{
    public function __construct(private readonly SmsGateway $gateway) {}

    /**
     * @param  array<string, string|int>  $params  named placeholders (:code, :name …)
     */
    public function sendTemplate(string $mobile, string $template, array $params = [], ?int $userId = null): SmsMessage
    {
        $definition = config("zaryab-sms.templates.{$template}");

        if (! is_array($definition)) {
            throw new InvalidArgumentException("Unknown SMS template [{$template}].");
        }

        $mobile = Mobile::normalize($mobile) ?? throw new InvalidArgumentException('Invalid mobile number.');
        // Provider (OTP) templates keep the config text; others may have an admin override.
        $source = ($definition['provider_template'] ?? false) ? $definition['text'] : (app(TemplateService::class)->text($template) ?? $definition['text']);
        $text = $this->render($source, $params);
        $sensitive = (bool) ($definition['sensitive'] ?? false);

        $message = SmsMessage::create([
            'user_id' => $userId,
            'recipient_hash' => KeyedHash::make('sms-recipient', $mobile),
            'recipient_masked' => Mobile::mask($mobile),
            'template' => $template,
            'body' => $sensitive ? null : $text,
            'driver' => $this->gateway->name(),
            'status' => SmsMessage::STATUS_QUEUED,
        ]);

        $tokens = array_map('strval', array_values(array_intersect_key($params, array_flip($definition['tokens'] ?? []))));

        SendSmsJob::dispatch($message->id, $mobile, $template, $tokens, $text, (bool) ($definition['provider_template'] ?? false));

        return $message;
    }

    private function render(string $text, array $params): string
    {
        foreach ($params as $key => $value) {
            $text = str_replace(':'.$key, (string) $value, $text);
        }

        return $text;
    }
}
