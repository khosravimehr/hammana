<?php

namespace App\Support\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditLogger
{
    /** Property names containing these fragments are never written to the audit log. */
    private const REDACTED_FRAGMENTS = ['password', 'otp', 'national_id', 'token', 'secret', 'api_key'];

    /** Property names redacted when they match exactly. */
    private const REDACTED_KEYS = ['code', 'card', 'card_number', 'birth_date', 'father_name'];

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(string $action, ?Model $subject = null, array $properties = [], ?User $actor = null): AuditLog
    {
        // In CLI/queue contexts the request has no REMOTE_ADDR, so ip() is null.
        $request = app()->bound('request') ? request() : null;
        $actor ??= Auth::user();

        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $this->redact($properties),
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
        ]);
    }

    /** @param array<string, mixed> $properties */
    private function redact(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (is_array($value)) {
                $properties[$key] = $this->redact($value);
            } elseif (Str::contains(Str::lower((string) $key), self::REDACTED_FRAGMENTS)
                || in_array(Str::lower((string) $key), self::REDACTED_KEYS, true)) {
                $properties[$key] = '[redacted]';
            }
        }

        return $properties;
    }
}
