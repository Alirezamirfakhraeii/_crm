<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Shared business visibility for both Inventory and Catalog.
 * Reads only the configured Holoo MainGroup, regardless of SideGroup.
 * Never modifies, removes, or reclassifies imported ERP records.
 */
final class InventoryReadScope
{
    public function resolve(?int $connectionId): array
    {
        $connections = DB::table('integration_connections')->where('is_enabled', true)
            ->when(!app()->environment(['local', 'testing']) || !config('inventory.allow_demo', false), fn ($q) => $q->where('system', '!=', 'demo'))
            ->orderByRaw("CASE WHEN system = 'holoo' THEN 0 ELSE 1 END")
            ->orderBy('id')->get(['id', 'name', 'system']);

        $connection = $connectionId === null
            ? $connections->first()
            : $connections->first(fn ($row) => (int) $row->id === $connectionId);

        abort_if($connectionId !== null && $connection === null, 404);
        $connectionId = $connection === null ? null : (int) $connection->id;
        $isHoloo = $connection?->system === 'holoo';

        $warehouseQuery = DB::table('warehouses')->where('integration_connection_id', $connectionId)
            ->where('is_present', true)->orderBy('id');

        // Use the configured business warehouse immediately, without waiting for the next sync.
        if ($isHoloo) {
            $warehouseQuery->where('external_erp_code', (string) config('inventory.price_reference_warehouse_code'));
        }

        $warehouses = $warehouseQuery->get();
        if ($isHoloo) {
            foreach ($warehouses as $warehouse) {
                $warehouse->include_in_total = true;
                $warehouse->is_price_reference = true;
            }
        }

        $warehouseIds = $warehouses->pluck('id')->map(fn ($id) => (int) $id)->all();
        $included = $warehouses->filter(fn ($row) => (bool) $row->include_in_total)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $references = $warehouses->filter(fn ($row) => (bool) $row->is_price_reference)->values();
        $reference = $references->count() === 1 ? $references->first() : null;

        // The timestamp belongs to the actual selected warehouse, not to a sync of
        // another location. Legacy/non-Holoo sources retain their full-snapshot timestamp.
        $observed = $isHoloo
            ? $reference?->last_synced_at
            : DB::table('integration_sync_runs')->where('integration_connection_id', $connectionId)
                ->where('resource', 'inventory')->where('status', 'succeeded')
                ->orderByDesc('source_observed_at')->value('source_observed_at');

        return [
            'connections' => $connections,
            'connection_id' => $connectionId,
            'warehouses' => $warehouses,
            'warehouse_ids' => $warehouseIds,
            'included_ids' => $included,
            'reference_id' => $reference === null ? null : (int) $reference->id,
            'reference_name' => $reference?->name,
            'observed' => $observed === null ? null : CarbonImmutable::parse($observed)->utc(),
        ];
    }

    public function items(array $scope, string $alias = 'i'): Builder
    {
        return DB::table('product_items as '.$alias)->whereIn($alias.'.warehouse_id', $scope['warehouse_ids'])
            ->where($alias.'.is_present', true)->where($alias.'.is_service', false);
    }
}
