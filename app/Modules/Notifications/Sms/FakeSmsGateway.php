<?php

namespace App\Modules\Notifications\Sms;

use App\Modules\Notifications\Contracts\SmsGateway;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * LOCAL DEVELOPMENT ONLY. Keeps the last messages in a JSON outbox under storage/
 * so developers can read OTP codes at /_dev/sms. The provider manager refuses this
 * driver when APP_ENV=production.
 */
class FakeSmsGateway implements SmsGateway
{
    public function __construct(private readonly string $outboxPath, private readonly int $keep = 50) {}

    public function name(): string
    {
        return 'fake';
    }

    public function send(string $mobile, string $text): SmsResult
    {
        return $this->store($mobile, $text);
    }

    public function sendTemplate(string $mobile, string $template, array $tokens, string $fallbackText): SmsResult
    {
        return $this->store($mobile, $fallbackText);
    }

    /** @return list<array{id: string, mobile: string, text: string, at: string}> */
    public function messages(): array
    {
        if (! File::exists($this->outboxPath)) {
            return [];
        }

        return json_decode(File::get($this->outboxPath), true) ?: [];
    }

    /** Latest message for a number (used by tests and the dev outbox). */
    public function latestFor(string $mobile): ?array
    {
        foreach ($this->messages() as $message) {
            if ($message['mobile'] === $mobile) {
                return $message;
            }
        }

        return null;
    }

    public function clear(): void
    {
        File::delete($this->outboxPath);
    }

    private function store(string $mobile, string $text): SmsResult
    {
        $id = (string) Str::ulid();
        $messages = $this->messages();
        array_unshift($messages, ['id' => $id, 'mobile' => $mobile, 'text' => $text, 'at' => now()->toIso8601String()]);

        File::ensureDirectoryExists(dirname($this->outboxPath));
        File::put($this->outboxPath, json_encode(array_slice($messages, 0, $this->keep), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), true);

        return SmsResult::sent($id);
    }
}
