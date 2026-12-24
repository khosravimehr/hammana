<?php

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Sms\SmsResult;

/**
 * Port for SMS providers. Adapters must never log message bodies or tokens.
 */
interface SmsGateway
{
    public function name(): string;

    /** Sends free text (invitations, alerts). */
    public function send(string $mobile, string $text): SmsResult;

    /**
     * Sends a provider-side template (fast/verification lines used for OTP).
     *
     * @param  array<int, string>  $tokens  ordered template tokens
     * @param  string  $fallbackText  rendered text, for providers without templates
     */
    public function sendTemplate(string $mobile, string $template, array $tokens, string $fallbackText): SmsResult;
}
