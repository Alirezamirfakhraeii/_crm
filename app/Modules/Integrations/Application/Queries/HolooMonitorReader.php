<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Application\Queries;

use App\Modules\Integrations\Application\Actions\QueueHolooOperation;
use App\Modules\Integrations\Application\Actions\ReadHolooWebhookStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * مدل خواندن داشبورد. کاملاً از دیتابیس CRM و Cache می‌خواند؛
 * باز شدن صفحه یا Refresh هرگز به هلو درخواست شبکه ارسال نمی‌کند.
 * شمارش HTTP در بازه ۲۴ ساعت به صورت یک Query و صفحه‌بندی گزارش در دیتابیس.
 */
final class HolooMonitorReader
{
    /** آماده‌سازی داده‌های امن برای Inertia؛ بدون اطلاعات ورود یا خروجی خام ERP. */
    public function execute(string $filter): array
    {
        $instance = (string) config('holoo.instance_key');
        $source = DB::table('integration_connections')->where('system', 'holoo')->where('instance_key', $instance)->first();
        $enabled = (bool) config('holoo.enabled') && ($source === null || (bool) $source->is_enabled);
        $runs = DB::table('integration_sync_runs')->where('integration_connection_id', $source?->id);
        $health = (clone $runs)->where('resource', 'health')->orderByDesc('id')->first();
        $success = (clone $runs)->where('resource', 'health')->where('status', 'succeeded')->orderByDesc('id')->first();
        $inventory = (clone $runs)->where('resource', 'inventory')->orderByDesc('id')->first();
        $warehouse = DB::table('warehouses')->where('integration_connection_id', $source?->id)
            ->where('external_erp_code', (string) config('inventory.price_reference_warehouse_code'))->where('is_present', true)->first(['name', 'last_synced_at']);

        $api = DB::table('integration_api_requests')->where('system', 'holoo')->where('instance_key', $instance);
        $lastHttp = (clone $api)->whereNotNull('http_status')->orderByDesc('finished_at')->orderByDesc('id')->first();
        $lastRequest = (clone $api)->orderByDesc('finished_at')->orderByDesc('id')->first();
        $counts = (clone $api)->where('finished_at', '>=', now()->subDay())->selectRaw("
            COUNT(*) AS total,
            SUM(CASE WHEN http_status BETWEEN 200 AND 299 THEN 1 ELSE 0 END) AS ok,
            SUM(CASE WHEN http_status BETWEEN 300 AND 399 THEN 1 ELSE 0 END) AS redirects,
            SUM(CASE WHEN http_status BETWEEN 400 AND 499 THEN 1 ELSE 0 END) AS client_errors,
            SUM(CASE WHEN http_status BETWEEN 500 AND 599 THEN 1 ELSE 0 END) AS server_errors,
            SUM(CASE WHEN http_status IS NULL THEN 1 ELSE 0 END) AS no_response,
            AVG(duration_ms) AS avg_ms
        ")->first();

        $logs = (clone $api)->when($filter === 'no_response', fn ($q) => $q->whereNull('http_status'));
        if (preg_match('/\A[2345]xx\z/', $filter)) {
            $start = (int) $filter[0] * 100;
            $logs->whereBetween('http_status', [$start, $start + 99]);
        }
        $records = $logs->orderByDesc('finished_at')->orderByDesc('id')->simplePaginate(25)->withQueryString()
            ->through(fn ($row) => [
                'id' => $row->id, 'endpoint' => $row->endpoint, 'method' => $row->method,
                'status' => $row->http_status === null ? null : (int) $row->http_status, 'duration_ms' => (int) $row->duration_ms,
                'at' => $this->iso($row->finished_at),
            ]);

        $stale = $health === null || $health->finished_at === null
            || CarbonImmutable::parse($health->finished_at)->lte(now()->subMinutes((int) config('holoo-monitor.stale_after_minutes', 15)));
        $state = !$enabled ? 'disabled' : ($health === null ? 'unknown' : ($stale ? 'stale' : ($health->status === 'succeeded' ? 'online' : 'error')));
        $details = $success?->details ? json_decode((string) $success->details, true) : null;
        $webhookFresh = $enabled && !$stale && $health?->status === 'succeeded' && $health?->id === $success?->id && is_array($details);
        $subscribed = $details['subscribed'] ?? null;
        return [
            'name' => $source?->name ?? (string) config('holoo.name', 'هلو آسا'),
            'enabled' => $enabled, 'state' => $state, 'stale' => $stale,
            'last_check_at' => $this->iso($health?->finished_at),
            'last_success_at' => $this->iso($success?->source_observed_at),
            'health_error' => $health?->error_code,
            'last_http' => $lastHttp ? ['status' => (int) $lastHttp->http_status, 'at' => $this->iso($lastHttp->finished_at)] : null,
            'last_request' => $lastRequest ? ['status' => $lastRequest->http_status === null ? null : (int) $lastRequest->http_status, 'at' => $this->iso($lastRequest->finished_at), 'duration_ms' => (int) $lastRequest->duration_ms] : null,
            'http' => [
                'total' => (int) $counts->total, 'ok' => (int) $counts->ok, 'redirects' => (int) $counts->redirects,
                'client_errors' => (int) $counts->client_errors, 'server_errors' => (int) $counts->server_errors,
                'no_response' => (int) $counts->no_response, 'avg_ms' => $counts->avg_ms === null ? null : (int) round((float) $counts->avg_ms),
            ],
            'inventory' => [
                'warehouse' => $warehouse?->name ?? 'انبار مرجع',
                'last_synced_at' => $this->iso($warehouse?->last_synced_at),
                'last_attempt_at' => $this->iso($inventory?->finished_at ?? $inventory?->started_at),
                'status' => $inventory?->status, 'rows' => (int) ($inventory?->rows_processed ?? 0), 'error' => $inventory?->error_code,
            ],
            'webhook' => [
                'checked_at' => $this->iso($success?->finished_at), 'fresh' => $webhookFresh,
                'running' => $details['running'] ?? null, 'error' => $details['running_error'] ?? null,
                'subscription_error' => $details['subscription_error'] ?? null,
                'tables' => array_map(fn ($name) => ['name' => $name, 'subscribed' => is_array($subscribed) ? in_array($name, $subscribed, true) : null], ReadHolooWebhookStatus::TABLES),
            ],
            'operations' => [
                'probe' => Cache::get(QueueHolooOperation::key($instance, 'probe')),
                'sync' => Cache::get(QueueHolooOperation::key($instance, 'sync')),
            ],
            'history' => (clone $runs)->whereIn('resource', ['inventory', 'health', 'customers'])->orderByDesc('id')->limit(12)->get()
                ->map(fn ($row) => ['id' => $row->id, 'resource' => $row->resource, 'status' => $row->status, 'rows' => (int) $row->rows_processed,
                    'started_at' => $this->iso($row->started_at), 'finished_at' => $this->iso($row->finished_at), 'error' => $row->error_code])->all(),
            'filter' => $filter, 'logs' => $records,
        ];
    }

    /** همه زمان‌ها UTC استاندارد هستند؛ تبدیل به تهران در React انجام می‌شود. */
    private function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc()->toIso8601String();
    }
}
