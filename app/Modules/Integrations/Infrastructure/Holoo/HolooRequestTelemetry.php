<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Infrastructure\Holoo;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * مسئول ثبت خودکار زمان و وضعیت HTTP همه درخواست‌های مجاز هلو.
 * این لایه روی HTTP Client لاراول نصب می‌شود و HolooClient قبلی را تغییر نمی‌دهد.
 * اگر ثبت گزارش شکست بخورد، مسیر اصلی دریافت اطلاعات هلو قطع نمی‌شود.
 */
final class HolooRequestTelemetry
{
    private bool $warned = false;

    /** اتصال به زنجیره Guzzle؛ پاسخ یا خطای اصلی بدون تغییر برگردانده می‌شود. */
    public function __invoke(callable $handler): callable
    {
        return function (RequestInterface $request, array $options) use ($handler) {
            $endpoint = $this->endpoint($request);
            if ($endpoint === null) {
                return $handler($request, $options);
            }

            $startedAt = now();
            $clock = hrtime(true);
            $instance = (string) config('holoo.instance_key');

            try {
                return $handler($request, $options)->then(
                    function (ResponseInterface $response) use ($request, $endpoint, $startedAt, $clock, $instance) {
                        $this->record($instance, $endpoint, $request->getMethod(), $response->getStatusCode(), $startedAt, $clock);
                        return $response;
                    },
                    function ($reason) use ($request, $endpoint, $startedAt, $clock, $instance) {
                        $status = $reason instanceof RequestException ? $reason->getResponse()?->getStatusCode() : null;
                        $this->record($instance, $endpoint, $request->getMethod(), $status, $startedAt, $clock);
                        return Create::rejectionFor($reason);
                    },
                );
            } catch (Throwable $exception) {
                $status = $exception instanceof RequestException ? $exception->getResponse()?->getStatusCode() : null;
                $this->record($instance, $endpoint, $request->getMethod(), $status, $startedAt, $clock);
                throw $exception;
            }
        };
    }

    /** تنها مقصد دقیق تنظیم‌شده هلو و نام‌های ثابت API قابل ثبت هستند. */
    private function endpoint(RequestInterface $request): ?string
    {
        if (!config('holoo.enabled') || !config('holoo-monitor.log_enabled')
            || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', (string) config('holoo.instance_key'))) {
            return null;
        }
        $base = parse_url((string) config('holoo.url'));
        $uri = $request->getUri();
        if (!is_array($base) || !isset($base['host'], $base['scheme'])) {
            return null;
        }
        $port = (int) ($base['port'] ?? (strtolower($base['scheme']) === 'https' ? 443 : 80));
        $actualPort = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
        $prefix = rtrim($base['path'] ?? '', '/').'/';
        if (strtolower($base['host']) !== strtolower($uri->getHost())
            || strtolower($base['scheme']) !== strtolower($uri->getScheme())
            || $port !== $actualPort || !str_starts_with($uri->getPath(), $prefix)) {
            return null;
        }
        $endpoint = substr($uri->getPath(), strlen($prefix));
        return in_array($endpoint, config('holoo-monitor.read_endpoints', []), true) ? $endpoint : null;
    }

    /** زمان سپری‌شده با ساعت یکنواخت محاسبه می‌شود؛ NULL یعنی پاسخ HTTP نرسیده است. */
    private function record(string $instance, string $endpoint, string $method, ?int $status, \DateTimeInterface $startedAt, int $clock): void
    {
        try {
            DB::table('integration_api_requests')->insert([
                'system' => 'holoo', 'instance_key' => $instance, 'endpoint' => $endpoint,
                'method' => $method, 'http_status' => $status,
                'duration_ms' => (int) round((hrtime(true) - $clock) / 1_000_000),
                'started_at' => $startedAt, 'finished_at' => now(),
            ]);
        } catch (Throwable) {
            if (!$this->warned) {
                $this->warned = true;
                // عمداً exception اصلی ثبت نمی‌شود، چون ممکن است حاوی اطلاعات حساس باشد.
                try {
                    Log::warning('HOLOO_MONITOR_TELEMETRY_UNAVAILABLE');
                } catch (Throwable) {
                    // اختلال در سیستم لاگ هم نباید درخواست اصلی را مختل کند.
                }
            }
        }
    }
}
