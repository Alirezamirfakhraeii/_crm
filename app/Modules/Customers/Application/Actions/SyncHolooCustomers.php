<?php

declare(strict_types=1);

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Infrastructure\Holoo\HolooCustomerNormalizer;
use App\Modules\Integrations\Infrastructure\Holoo\HolooClient;
use App\Modules\Integrations\Infrastructure\Holoo\HolooException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * همگام‌سازی خواندنی Customer از هلو به CRM.
 * داده دریافتی ابتدا کامل اعتبارسنجی می‌شود؛ واردات دسته‌ای و تراکنشی است.
 * رکوردهای مشتری تکراری با ErpCode شناسایی می‌شوند؛ تغییر هویت یا حذف خودکار نداریم.
 */
final class SyncHolooCustomers
{
    public function __construct(private readonly HolooClient $client, private readonly HolooCustomerNormalizer $normalizer) {}

    /** dry-run هیچ مشتری یا پروفایل مالی ایجاد نمی‌کند. درخواست هلو همچنان فقط GET است. */
    public function execute(bool $apply = false): array
    {
        $this->client->validateConfiguration();
        $instance = (string) config('holoo.instance_key');
        $lock = Cache::lock('holoo:customers-sync:'.$instance, 900);
        if (!$lock->get()) throw new HolooException('CUSTOMER_SYNC_BUSY');
        $started = now();
        $connection = null;
        try {
            $source = DB::table('integration_connections')->where('system', 'holoo')->where('instance_key', $instance);
            if ($apply) {
                DB::table('integration_connections')->insertOrIgnore([
                    'system' => 'holoo', 'instance_key' => $instance, 'name' => (string) config('holoo.name', 'هلو آسا'),
                    'is_enabled' => true, 'created_at' => $started, 'updated_at' => $started,
                ]);
            }
            $connection = $source->first();
            if ($connection && !$connection->is_enabled) throw new HolooException('HOLOO_CONNECTION_DISABLED');
            $snapshot = $this->normalizer->normalize($this->client->get('Customer', ['purchaser' => 'true']));
            $observed = now();
            $result = ['received' => $snapshot['received'], 'purchasers' => count($snapshot['rows']), 'skipped' => $snapshot['skipped'], 'created' => 0];
            if (!$apply) return $result;

            // آخرین پاسخ خالی باعث حذف هیچ داده‌ای نمی‌شود؛ اگر قبلاً داده داشتیم هشدار می‌دهیم.
            if ($snapshot['rows'] === [] && DB::table('customer_identities')->where('system', 'holoo')->where('instance_key', $instance)->exists()) {
                throw new HolooException('CUSTOMER_EMPTY_RESPONSE');
            }
            $result = DB::transaction(function () use ($snapshot, $instance, $connection, $started, $observed, $result): array {
                foreach (array_chunk($snapshot['rows'], 100) as $chunk) {
                    $result['created'] += $this->importChunk($chunk, $instance, $observed);
                }
                $this->record($connection->id, $started, $observed, 'succeeded', $result['purchasers'], null, $result);
                return $result;
            });
            return $result;
        } catch (Throwable $e) {
            $code = $e instanceof HolooException ? $e->reason : 'CUSTOMER_SYNC_FAILED';
            if ($apply && $connection !== null) {
                try {
                    $this->record($connection->id, $started, null, 'failed', 0, $code, null);
                } catch (Throwable) {
                    // عمداً جزئیات خام خطای بانک یا هلو در گزارش ذخیره نمی‌شود.
                }
            }
            throw new HolooException($code);
        } finally {
            $lock->release();
        }
    }

    /**
     * یک دسته را با تعداد قطعاً محدود Query وارد می‌کند.
     * مشتری موجود از روی identity پیدا می‌شود؛ فیلدهای فروش، یادداشت و مخاطب CRM دست نمی‌خورند.
     */
    private function importChunk(array $chunk, string $instance, \DateTimeInterface $at): int
    {
        $query = fn () => DB::table('customer_identities')->where('system', 'holoo')->where('instance_key', $instance)
            ->whereIn('external_id', array_column($chunk, 'external_id'));
        $identities = $query()->get()->keyBy(fn ($row) => 'erp:'.$row->external_id);
        $new = [];
        foreach ($chunk as $row) {
            if ($identities->has('erp:'.$row['external_id'])) continue;
            // کد CRM مستقل از Code هلو است و هویت خارجی در جدول identity باقی می‌ماند.
            $code = 'H-'.substr(hash('sha256', $instance.'|'.$row['external_id']), 0, 28);
            $new[] = [
                'uuid' => (string) Str::uuid(), 'customer_code' => $code,
                'display_name' => $row['profile']['name'], 'entity_type' => $row['profile']['entity_type'],
                'lifecycle_status' => 'unknown', 'is_active' => true,
                'created_at' => $at, 'updated_at' => $at,
            ];
        }
        if ($new !== []) {
            // Insist on uniqueness: اگر برخورد کد رخ دهد کل تراکنش ناموفق می‌شود؛ ادغام خودکار ممنوع.
            DB::table('customers')->insert($new);
            $customerIds = DB::table('customers')->whereIn('customer_code', array_column($new, 'customer_code'))->pluck('id', 'customer_code');
        } else {
            $customerIds = collect();
        }
        $identityRows = [];
        foreach ($chunk as $row) {
            $existing = $identities->get('erp:'.$row['external_id']);
            $code = 'H-'.substr(hash('sha256', $instance.'|'.$row['external_id']), 0, 28);
            $identityRows[] = [
                'customer_id' => $existing?->customer_id ?? $customerIds->get($code),
                'system' => 'holoo', 'instance_key' => $instance, 'external_id' => $row['external_id'],
                'external_code' => $row['external_code'], 'last_synced_at' => $at,
                'created_at' => $at, 'updated_at' => $at,
            ];
        }
        DB::table('customer_identities')->upsert($identityRows, ['system','instance_key','external_id'], ['external_code','last_synced_at','updated_at']);
        $identityIds = $query()->get(['id','external_id'])->keyBy(fn ($row) => 'erp:'.$row->external_id);
        $profiles = [];
        foreach ($chunk as $row) {
            $profiles[] = [
                ...$row['profile'],
                'customer_identity_id' => $identityIds->get('erp:'.$row['external_id'])->id,
                'last_synced_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ];
        }
        DB::table('customer_holoo_profiles')->upsert($profiles, ['customer_identity_id'],
            array_values(array_diff(array_keys($profiles[0]), ['customer_identity_id','created_at'])));
        return count($new);
    }

    /** تاریخچه مشترک ASA-016؛ فقط شمارش و کد خطا، نه مشخصات مشتری یا توکن. */
    private function record(int $connection, \DateTimeInterface $started, ?\DateTimeInterface $observed, string $status, int $count, ?string $code, ?array $details): void
    {
        DB::table('integration_sync_runs')->insert([
            'integration_connection_id' => $connection, 'resource' => 'customers',
            'status' => $status, 'started_at' => $started, 'finished_at' => now(),
            'source_observed_at' => $observed, 'rows_processed' => $count, 'error_code' => $code,
            'details' => $details === null ? null : json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => $started, 'updated_at' => now(),
        ]);
    }
}
