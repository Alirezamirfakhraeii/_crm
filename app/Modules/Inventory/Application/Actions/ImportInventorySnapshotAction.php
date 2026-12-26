<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ImportInventorySnapshotAction
{
    /**
     * All dimension and product changes commit together. Import only verified complete
     * snapshots; a failed/partial fetch must never reset quantities to zero.
     *
     * @param array<string,mixed> $snapshot Normalized by HolooSnapshotReader.
     */
    public function execute(array $snapshot, ?string $warehouseScope = null): bool
    {
        // Explicit scoped imports may only update the one fully fetched warehouse.
        // File-based imports retain the existing full-snapshot behavior.
        if ($warehouseScope !== null && (
            $snapshot['system'] !== 'holoo'
            || array_column($snapshot['warehouses'], 'external_erp_code') !== [$warehouseScope]
        )) {
            throw new InvalidArgumentException('Snapshot does not match its warehouse scope.');
        }

        return DB::transaction(function () use ($snapshot, $warehouseScope): bool {
            $now = now();
            $identity = ['system' => $snapshot['system'], 'instance_key' => $snapshot['instance_key']];
            DB::table('integration_connections')->insertOrIgnore([
                ...$identity, 'name' => $snapshot['name'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $connection = DB::table('integration_connections')->where($identity)->lockForUpdate()->first();
            if ($connection === null || !$connection->is_enabled) {
                throw new InvalidArgumentException('Source connection is disabled.');
            }
            $connectionId = $connection->id;
            $latest = DB::table('integration_sync_runs')
                ->where('integration_connection_id', $connectionId)
                ->where('resource', 'inventory')
                ->where('status', 'succeeded')
                ->orderByDesc('source_observed_at')->first();

            if ($latest !== null) {
                $latestTime = CarbonImmutable::parse($latest->source_observed_at)->utc();
                if ($snapshot['observed_at']->equalTo($latestTime) && $latest->source_hash === $snapshot['hash']) {
                    return false; // Idempotent exact replay.
                }
                if ($snapshot['observed_at']->lessThanOrEqualTo($latestTime)) {
                    throw new InvalidArgumentException('Older or conflicting snapshot; no changes made.');
                }
            }

            $runId = DB::table('integration_sync_runs')->insertGetId([
                'integration_connection_id' => $connectionId,
                'resource' => 'inventory',
                'status' => 'running',
                'source_observed_at' => $snapshot['observed_at'],
                'source_hash' => $snapshot['hash'],
                'started_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $stamp = ['created_at' => $now, 'updated_at' => $now];

            // Preserve a canonical catalog name, rather than allowing every warehouse to overwrite it.
            $productIds = [];
            foreach (array_chunk($snapshot['products'], 300) as $products) {
                DB::table('products')->insertOrIgnore(array_map(fn ($p) => [...$p, ...$stamp], $products));
                foreach (DB::table('products')->whereIn('code', array_column($products, 'code'))->pluck('id', 'code') as $code => $id) {
                    $productIds[$code] = $id;
                }
            }

            $seenWarehouses = [];
            foreach ($snapshot['warehouses'] as $warehouse) {
                $external = $warehouse['external_erp_code'];
                DB::table('warehouses')->upsert([[
                    'integration_connection_id' => $connectionId,
                    'external_erp_code' => $external,
                    'name' => $warehouse['name'],
                    'include_in_total' => $warehouse['include_in_total'],
                    'is_price_reference' => $warehouse['is_price_reference'],
                    'is_present' => true,
                    'last_synced_at' => $snapshot['observed_at'],
                    ...$stamp,
                ]], ['integration_connection_id', 'external_erp_code'], [
                    'name', 'include_in_total', 'is_price_reference', 'is_present', 'last_synced_at', 'updated_at',
                ]);
                $warehouseId = DB::table('warehouses')
                    ->where('integration_connection_id', $connectionId)->where('external_erp_code', $external)->value('id');
                $seenWarehouses[] = $warehouseId;

                $categoryIds = [];
                foreach (array_chunk(array_values($warehouse['categories']), 300) as $categories) {
                    DB::table('categories')->upsert(array_map(fn ($cat) => [
                        ...$cat, 'warehouse_id' => $warehouseId, 'is_present' => true, ...$stamp,
                    ], $categories), ['warehouse_id', 'external_erp_code'], ['name', 'is_present', 'updated_at']);
                    foreach (DB::table('categories')->where('warehouse_id', $warehouseId)
                        ->whereIn('external_erp_code', array_column($categories, 'external_erp_code'))->pluck('id', 'external_erp_code') as $code => $id) {
                        $categoryIds[$code] = $id;
                    }
                }
                DB::table('categories')->where('warehouse_id', $warehouseId)->where('is_present', true)
                    ->whereNotIn('id', array_values($categoryIds))->update(['is_present' => false, 'updated_at' => $now]);

                foreach (array_chunk($warehouse['items'], 300) as $items) {
                    $rows = [];
                    foreach ($items as $item) {
                        $row = $item;
                        unset($row['code'], $row['category_code'], $row['prices']);
                        $rows[] = [
                            ...$row,
                            'product_id' => $productIds[$item['code']],
                            'warehouse_id' => $warehouseId,
                            'category_id' => $item['category_code'] === null ? null : $categoryIds[$item['category_code']],
                            'is_present' => true,
                            'last_synced_at' => $snapshot['observed_at'],
                            'last_seen_sync_run_id' => $runId,
                            ...$stamp,
                        ];
                    }
                    $updates = array_values(array_diff(array_keys($rows[0]), ['warehouse_id', 'external_erp_code', 'created_at']));
                    DB::table('product_items')->upsert($rows, ['warehouse_id', 'external_erp_code'], $updates);
                    $itemIds = DB::table('product_items')->where('warehouse_id', $warehouseId)
                        ->whereIn('external_erp_code', array_column($rows, 'external_erp_code'))->pluck('id', 'external_erp_code');
                    // Avoid rewriting every price tier every hour when it has not changed.
                    $existingPrices = DB::table('product_prices')
                        ->whereIn('product_item_id', $itemIds->values()->all())
                        ->where('currency', 'IRR')->get(['product_item_id', 'type', 'amount'])
                        ->keyBy(fn ($price) => $price->product_item_id.':'.$price->type);
                    $prices = [];
                    foreach ($items as $item) {
                        $itemId = $itemIds[$item['external_erp_code']];
                        foreach ($item['prices'] as $type => $amount) {
                            $existing = $existingPrices->get($itemId.':'.$type);
                            if (($existing === null && $amount === null) ||
                                ($existing !== null && $this->decimalKey($existing->amount) === $this->decimalKey($amount))) {
                                continue;
                            }
                            $prices[] = [
                                'product_item_id' => $itemId,
                                'type' => $type, 'currency' => 'IRR', 'amount' => $amount, ...$stamp,
                            ];
                        }
                    }
                    foreach (array_chunk($prices, 500) as $chunk) {
                        DB::table('product_prices')->upsert($chunk, ['product_item_id', 'type', 'currency'], ['amount', 'updated_at']);
                    }
                }

                // Historical identities remain available for future orders; never erase or zero them.
                DB::table('product_items')->where('warehouse_id', $warehouseId)->where('is_present', true)
                    ->where(fn ($q) => $q->whereNull('last_seen_sync_run_id')->orWhere('last_seen_sync_run_id', '!=', $runId))
                    ->update(['is_present' => false, 'updated_at' => $now]);
            }
            $outside = DB::table('warehouses')->where('integration_connection_id', $connectionId)->where('is_present', true)
                ->whereNotIn('id', $seenWarehouses);
            if ($warehouseScope === null) {
                // Full source snapshot: absence really means the group is gone.
                $outside->update([
                    'is_present' => false, 'include_in_total' => false, 'is_price_reference' => false, 'updated_at' => $now,
                ]);
            } else {
                // A group outside the scope was NOT observed. Keep its last snapshot
                // and present flags unchanged; only remove old operational policy flags.
                $outside->where(fn ($q) => $q->where('include_in_total', true)->orWhere('is_price_reference', true))
                    ->update(['include_in_total' => false, 'is_price_reference' => false, 'updated_at' => $now]);
            }
            DB::table('integration_sync_runs')->where('id', $runId)->update([
                'status' => 'succeeded', 'finished_at' => now(), 'rows_processed' => $snapshot['item_count'], 'updated_at' => now(),
            ]);

            return true;
        }, 3);
    }

    private function decimalKey(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $parts = explode('.', (string) $value, 2);
        $whole = ltrim($parts[0], '0');
        $fraction = rtrim($parts[1] ?? '', '0');
        return ($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);
    }
}
