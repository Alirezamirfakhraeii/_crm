<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Application\Actions;

use App\Modules\Integrations\Jobs\RunHolooOperation;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * درخواست دستی پنل (سلامت، موجودی و مشتریان) را به صف اختصاصی هلو می‌فرستد.
 * قفل اتمیک مشترک بین کاربران مانع ارسال چندباره یک عملیات می‌شود.
 * وضعیت صف در Cache نگهداری می‌شود؛ تاریخچه واقعی در integration_sync_runs است.
 */
final class QueueHolooOperation
{
    /** کلید ثابت Cache مختص یک اتصال و یک نوع عملیات. */
    public static function key(string $instance, string $operation): string
    {
        return 'holoo:monitor:'.$instance.':'.$operation;
    }

    /** پذیرش درخواست بدون منتظر ماندن برای پاسخ ERP. */
    public function execute(string $operation): void
    {
        abort_unless(in_array($operation, ['probe', 'sync', 'customers'], true), 404);
        $instance = (string) config('holoo.instance_key');
        abort_unless(config('holoo.enabled') && preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $instance), 409, 'ارتباط هلو فعال نیست.');
        abort_if(DB::table('integration_connections')->where('system', 'holoo')->where('instance_key', $instance)->where('is_enabled', false)->exists(), 409, 'اتصال غیرفعال است.');

        $key = self::key($instance, $operation);
        $lock = Cache::lock($key.':lock', 1800);
        if (!$lock->get()) {
            return;
        }
        // حتی پس از پایان Job، تا ۳۰ ثانیه از اجرای دوباره توسط کاربران دیگر جلوگیری می‌شود.
        $recent = Cache::get($key);
        if (is_array($recent) && in_array($recent['state'] ?? null, ['succeeded', 'failed'], true)
            && \Carbon\CarbonImmutable::parse($recent['updated_at'])->gt(now()->subSeconds(30))) {
            $lock->release();
            return;
        }
        $id = (string) Str::uuid();
        try {
            Cache::put($key, ['id' => $id, 'state' => 'queued', 'updated_at' => now()->toIso8601String()], now()->addMinutes(30));
            Bus::dispatch(new RunHolooOperation($instance, $operation, $id, $lock->owner()));
        } catch (Throwable) {
            try {
                Cache::put($key, ['id' => $id, 'state' => 'failed', 'updated_at' => now()->toIso8601String()], now()->addMinutes(30));
            } finally {
                $lock->release();
            }
        }
    }
}
