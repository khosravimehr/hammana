<?php

namespace App\Modules\Identity\Providers;

use App\Support\Iran\Jalali;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Minimal Zohal inquiry client (https://zohal.io). Requests are JSON POSTs to
 * {base_url}/{path} with a Bearer token; responses look like
 *   {"result": 1, "response_body": {"data": {"matched": true, ...}}, "message": "..."}
 *
 * IMPORTANT: verify the endpoint paths and field names against the Zohal panel
 * documentation of the purchased plan before go-live (they are configurable).
 * The response body may contain identity data: it is never logged or stored.
 */
class ZohalClient
{
    private const RETRYABLE_HTTP = [408, 425, 429, 500, 502, 503, 504];

    /** @param array{base_url: string, token: ?string, paths: array<string, string>, timeout: int} $config */
    public function __construct(private readonly array $config) {}

    /**
     * @param  array<string, string>  $payload
     * @return array{ok: bool, retryable: bool, code: ?string, data: array<string, mixed>, reference: ?string}
     */
    public function post(string $pathKey, #[\SensitiveParameter] array $payload): array
    {
        $url = rtrim($this->config['base_url'], '/').'/'.ltrim($this->config['paths'][$pathKey] ?? $pathKey, '/');

        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return $this->fail(true, 'zohal_configuration');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->withToken((string) $this->config['token'])
                ->timeout($this->config['timeout'] ?? 15)
                ->post($url, $payload);
        } catch (ConnectionException) {
            return $this->fail(true, 'zohal_connection');
        } catch (Throwable) {
            return $this->fail(true, 'zohal_transport');
        }

        if (in_array($response->status(), self::RETRYABLE_HTTP, true) || $response->serverError()) {
            return $this->fail(true, 'zohal_http_'.$response->status());
        }

        if ($response->status() === 401 || $response->status() === 403) {
            // Credentials/plan problem: an operator must fix it; keep the member unblocked.
            return $this->fail(true, 'zohal_auth');
        }

        if (! $response->successful()) {
            return $this->fail(true, 'zohal_http_'.$response->status());
        }

        $json = $response->json();
        if (! is_array($json)) {
            return $this->fail(true, 'zohal_malformed');
        }

        $data = $json['response_body']['data'] ?? [];
        $reference = $json['response_body']['request_id'] ?? $json['request_id'] ?? $response->header('X-Request-Id') ?: null;

        if (! in_array($json['result'] ?? null, [1, '1'], true) || ! is_array($data)) {
            return $this->fail(true, 'zohal_malformed');
        }

        return [
            'ok' => true, 'retryable' => false, 'code' => null, 'data' => $data,
            'reference' => is_string($reference) || is_int($reference) ? (string) $reference : null,
        ];
    }

    public static function jalaliDate(\DateTimeInterface $date): string
    {
        return Jalali::toInput($date); // 1370/01/31 with Latin digits
    }

    /** @return array{ok: bool, retryable: bool, code: string, data: array<string, mixed>, reference: null} */
    private function fail(bool $retryable, string $code): array
    {
        return ['ok' => false, 'retryable' => $retryable, 'code' => $code, 'data' => [], 'reference' => null];
    }
}
