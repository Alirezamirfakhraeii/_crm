<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Application\Actions;

use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * سلامت واقعی ارتباط: Login (یا توکن معتبر موجود) سپس MainGroup و وجود انبار عدل.
 * وضعیت وب‌هوک مستقل بررسی می‌شود تا خرابی آن به اشتباه قطعی API تلقی نشود.
 * از integration_connections و integration_sync_runs قبلی استفاده می‌کند.
 */
final class ProbeHolooConnection
{
    public function __construct(private readonly HolooClient $client, private readonly ReadHolooWebhookStatus $webhooks)
    {
    }

    /** نتیجه آزمایش را در CRM ثبت می‌کند؛ هیچ عملیات تغییر روی هلو انجام نمی‌شود. */
    public function execute(): string
    {
        $instance = (string) config('holoo.instance_key');
        if (!config('holoo.enabled') || !preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $instance)) {
            return 'HOLOO_DISABLED_OR_INVALID';
        }
        $lock = Cache::lock('holoo:health:'.$instance, 900);
        if (!$lock->get()) {
            return 'HEALTH_BUSY';
        }
        try {
            return $this->probe($instance);
        } finally {
            $lock->release();
        }
    }

    /** برای هر بررسی یک رکورد؛ آخرین موفقیت و آخرین تلاش مستقل باقی می‌مانند. */
    private function probe(string $instance): string
    {
        $started = now();
        $connection = DB::table('integration_connections')->where('system', 'holoo')->where('instance_key', $instance);
        DB::table('integration_connections')->insertOrIgnore([
            'system' => 'holoo', 'instance_key' => $instance, 'name' => (string) config('holoo.name', 'هلو آسا'),
            'is_enabled' => true, 'created_at' => $started, 'updated_at' => $started,
        ]);
        $source = $connection->first();
        if ($source === null || !$source->is_enabled) {
            return 'HOLOO_CONNECTION_DISABLED';
        }

        $error = null;
        $count = 0;
        $details = null;
        $observed = null;
        try {
            $groups = $this->client->get('MainGroup')['mainGroup'] ?? null;
            if (!is_array($groups) || !array_is_list($groups) || $groups === []) {
                throw new HolooException('MAIN_GROUP_INVALID_RESPONSE');
            }
            $code = (string) config('inventory.price_reference_warehouse_code');
            $found = false;
            foreach ($groups as $group) {
                if (!is_array($group) || !is_string($group['ErpCode'] ?? null) || !is_string($group['Name'] ?? null)) {
                    throw new HolooException('MAIN_GROUP_INVALID_ROW');
                }
                $found = $found || $group['ErpCode'] === $code;
            }
            if (!$found) {
                throw new HolooException('REFERENCE_WAREHOUSE_NOT_FOUND');
            }
            $count = count($groups);
            $observed = now();
            $details = $this->webhooks->execute();
        } catch (HolooException $e) {
            $error = substr($e->reason, 0, 100);
        } catch (Throwable) {
            $error = 'HEALTH_CHECK_FAILED';
        }
        DB::table('integration_sync_runs')->insert([
            'integration_connection_id' => $source->id, 'resource' => 'health',
            'status' => $error === null ? 'succeeded' : 'failed',
            'source_observed_at' => $observed, 'started_at' => $started, 'finished_at' => now(),
            'rows_processed' => $count, 'error_code' => $error,
            'details' => $details === null ? null : json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => $started, 'updated_at' => now(),
        ]);
        return $error ?? 'OK';
    }
}
