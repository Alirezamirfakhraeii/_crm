<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Infrastructure\Holoo;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Shared read-only Holoo API client. The only POST is authentication. */
final class HolooClient
{
    // تمام مصرف‌کنندگان هلو فقط از این مسیرهای خواندنی استفاده می‌کنند.
    // POST فقط در Login مجاز است؛ ثبت یا تغییر وب‌هوک در این Client وجود ندارد.
    private const READ_ENDPOINTS = [
        'MainGroup',
        'SideGroup',
        'Product',
        'Customer',
        'webhookController/isWebhookRunning',
        'Webhook/isWebhookRunning',
        'Webhook/subscribe',
        'webhook/subscribe',
    ];

    public function validateConfiguration(): void
    {
        if (! config('holoo.enabled')) {
            throw new HolooException('HOLOO_DISABLED');
        }

        $url = (string) config('holoo.url');
        $parts = parse_url($url);
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! is_array($parts)
            || !(
                strtolower($parts['scheme'] ?? '') === 'https'
                || (
                    strtolower($parts['scheme'] ?? '') === 'http'
                    && app()->environment('local')
                    && config('holoo.allow_http', false)
                )
            )
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || ! isset($parts['host'])) {
            throw new HolooException('HOLOO_HTTPS_URL_REQUIRED');
        }

        $password = (string) config('holoo.password_base64');
        if (trim((string) config('holoo.username')) === '' || trim((string) config('holoo.database')) === ''
            || $password === '' || base64_decode($password, true) === false) {
            throw new HolooException('HOLOO_CREDENTIALS_MISSING_OR_INVALID');
        }
        if (! preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', (string) config('holoo.instance_key'))) {
            throw new HolooException('HOLOO_INSTANCE_KEY_INVALID');
        }
    }

    /** @param array<string, string> $query @return array<string,mixed>|list<mixed> */
    public function get(string $endpoint, array $query = []): array
    {
        $this->validateConfiguration();
        if (! in_array($endpoint, self::READ_ENDPOINTS, true)) {
            throw new HolooException('ENDPOINT_NOT_ALLOWED');
        }
        $token = $this->token();
        $response = $this->request($endpoint, $query, $token);
        if ($response->status() === 401) {
            Cache::forget($this->tokenKey());
            $response = $this->request($endpoint, $query, $this->token());
        }

        return $this->decode($response, $endpoint);
    }

    private function baseRequest(): PendingRequest
    {
        return Http::acceptJson()->asJson()
            ->connectTimeout((int) config('holoo.connect_timeout', 10))
            ->timeout((int) config('holoo.timeout', 60))
            ->withOptions(['allow_redirects' => false, 'verify' => true]);
    }

    private function url(string $endpoint): string
    {
        return rtrim((string) config('holoo.url'), '/').'/'.$endpoint;
    }

    private function tokenKey(): string
    {
        return 'holoo:read-token:v1:'.hash('sha256', implode('|', [
            (string) config('holoo.url'), (string) config('holoo.username'),
            (string) config('holoo.database'), (string) config('holoo.instance_key'),
            hash('sha256', (string) config('holoo.password_base64')),
        ]));
    }

    private function token(): string
    {
        $key = $this->tokenKey();
        $cached = Cache::get($key);
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                Cache::forget($key);
            }
        }

        return Cache::lock($key.':login-lock', 90)->block(15, function () use ($key): string {
            $cached = Cache::get($key);
            if (is_string($cached)) {
                try {
                    return Crypt::decryptString($cached);
                } catch (Throwable) {
                    Cache::forget($key);
                }
            }
            try {
                $response = $this->baseRequest()->post($this->url('Login'), [
                    'userinfo' => [
                        'username' => (string) config('holoo.username'),
                        'userpass' => (string) config('holoo.password_base64'),
                        'dbname' => (string) config('holoo.database'),
                    ],
                ]);
            } catch (ConnectionException) {
                throw new HolooException('LOGIN_CONNECTION_FAILED');
            }
            $payload = $this->decode($response, 'Login');
            $state = data_get($payload, 'Login.State');
            $token = data_get($payload, 'Login.Token');
            if (! ($state === true || (is_string($state) && strtolower(trim($state)) === 'true'))
                || ! is_string($token)) {
                throw new HolooException('LOGIN_REJECTED', $response->status());
            }
            $token = trim((string) preg_replace('/^Bearer\s+/i', '', trim($token)));
            if ($token === '' || strlen($token) > 16384 || preg_match('/[\x00-\x20\x7f]/', $token)) {
                throw new HolooException('LOGIN_INVALID_TOKEN');
            }
            Cache::put($key, Crypt::encryptString($token), now()->addMinutes((int) config('holoo.token_cache_minutes', 10)));

            return $token;
        });
    }

    /** @param array<string,string> $query */
    private function request(string $endpoint, array $query, string $token): Response
    {
        try {
            return $this->baseRequest()->withToken($token)->get($this->url($endpoint), $query);
        } catch (ConnectionException) {
            throw new HolooException($endpoint.'_CONNECTION_FAILED');
        }
    }

    /** @return array<string,mixed>|list<mixed> */
    private function decode(Response $response, string $endpoint): array
    {
        if (! $response->successful()) {
            throw new HolooException($endpoint.'_HTTP_ERROR', $response->status());
        }
        if (strlen($response->body()) > 30 * 1024 * 1024) {
            throw new HolooException($endpoint.'_RESPONSE_TOO_LARGE');
        }
        try {
            $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new HolooException($endpoint.'_INVALID_JSON', $response->status());
        }
        // بعضی نسخه‌های هلو وضعیت وب‌هوک را مستقیماً به صورت boolean می‌فرستند.
        if (in_array($endpoint, ['webhookController/isWebhookRunning', 'Webhook/isWebhookRunning'], true)
            && is_bool($data)) {
            return ['isWebhookRunning' => $data];
        }
        if (! is_array($data) || ($data === [] && ! preg_match('/\A\s*\[\s*\]\s*\z/', $response->body()))) {
            throw new HolooException($endpoint.'_INVALID_RESPONSE', $response->status());
        }

        return $data;
    }
}
