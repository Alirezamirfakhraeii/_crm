<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Application\Actions\ProbeHolooConnection;
use App\Modules\Integrations\Application\Actions\QueueHolooOperation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * اجرای عملیات سنگین در Worker، نه در درخواست وب کاربر.
 * عملیات sync همان دستور موجود ASA-014/015 را صدا می‌زند تا معماری واردات تکرار نشود.
 * هیچ داده یا رمز هلو داخل Job ذخیره نمی‌شود؛ فقط نام اتصال و شناسه عملیات.
 */
final class RunHolooOperation implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 540;
    public bool $failOnTimeout = true;

    public function __construct(public string $instance, public string $operation, public string $operationId, public string $owner)
    {
        $this->onConnection('holoo-monitor')->onQueue('integrations');
    }

    /** اجرای واقعی؛ عملیات منقضی یا اتصال عوض‌شده نادیده گرفته می‌شود. */
    public function handle(ProbeHolooConnection $probe): void
    {
        $key = QueueHolooOperation::key($this->instance, $this->operation);
        $lock = Cache::restoreLock($key.':lock', $this->owner);
        if (!$lock->isOwnedByCurrentProcess()) {
            return;
        }
        try {
            // اگر Worker بیش از بیست دقیقه خاموش بوده، Job کهنه شروع نمی‌شود.
            $pending = Cache::get($key);
            if (!is_array($pending) || ($pending['id'] ?? null) !== $this->operationId
                || \Carbon\CarbonImmutable::parse($pending['updated_at'])->lte(now()->subMinutes(20))) {
                $this->setState('failed');
                return;
            }
            $this->setState('running');
            if (!config('holoo.enabled') || config('holoo.instance_key') !== $this->instance
                || DB::table('integration_connections')->where('system', 'holoo')->where('instance_key', $this->instance)->where('is_enabled', false)->exists()) {
                $this->setState('failed');
                return;
            }
            $ok = match ($this->operation) {
                'probe' => $probe->execute() === 'OK',
                'sync' => Artisan::call('inventory:sync-holoo', ['--apply' => true]) === 0,
                // ASA-017: استفاده از همان صف و دستور Sync مشتریان.
                'customers' => Artisan::call('customers:sync-holoo', ['--apply' => true]) === 0,
                default => false,
            };
            $this->setState($ok ? 'succeeded' : 'failed');
        } catch (Throwable) {
            // خطای اصلی یا خروجی Artisan ثبت نمی‌شود؛ گزارش‌های امن در بخش تاریخچه هستند.
            $this->setState('failed');
        } finally {
            $lock->release();
        }
    }

    /** هنگام timeout یا شکست صف، وضعیت قابل مشاهده و قفل پاک می‌شوند. */
    public function failed(?Throwable $exception): void
    {
        $lock = Cache::restoreLock(QueueHolooOperation::key($this->instance, $this->operation).':lock', $this->owner);
        if ($lock->isOwnedByCurrentProcess()) {
            try {
                $this->setState('failed');
            } finally {
                $lock->release();
            }
        }
    }

    /** نتیجه یک Job قدیمی نباید وضعیت درخواست جدید را بازنویسی کند. */
    private function setState(string $state): void
    {
        $key = QueueHolooOperation::key($this->instance, $this->operation);
        $current = Cache::get($key);
        if (!is_array($current) || ($current['id'] ?? null) !== $this->operationId) {
            return;
        }
        Cache::put($key, ['id' => $this->operationId, 'state' => $state, 'updated_at' => now()->toIso8601String()], now()->addMinutes(30));
    }
}
