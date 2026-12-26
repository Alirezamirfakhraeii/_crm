<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Application\Actions;

use App\Modules\Inventory\Application\Services\InventoryReadScope;
use Illuminate\Support\Facades\DB;

final class ListInventoryAction
{
    public function __construct(private readonly InventoryReadScope $scope) {}

    /** @return array<string,mixed> */
    public function execute(?int $connectionId, ?int $warehouseId, string $search): array
    {
        // Read a consistent view even when a new full snapshot commits during pagination.
        return DB::transaction(function () use ($connectionId, $warehouseId, $search): array {
            if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $this->read($connectionId, $warehouseId, $search);
        });
    }

    /** @return array<string,mixed> */
    private function read(?int $connectionId, ?int $warehouseId, string $search): array
    {
        $context = $this->scope->resolve($connectionId);
        $connections = $context['connections'];
        $connectionId = $context['connection_id'];
        $warehouses = $context['warehouses'];
        $warehouseIds = $context['warehouse_ids'];
        if ($warehouseId !== null) {
            abort_unless(in_array($warehouseId, $warehouseIds, true), 404);
        }
        $included = $context['included_ids'];
        $referenceId = $context['reference_id'];

        // Names and visible product identities must come from the selected source/warehouse.
        $visible = $this->scope->items($context)
            ->when($warehouseId !== null, fn ($q) => $q->where('i.warehouse_id', $warehouseId))
            ->groupBy('i.product_id')->selectRaw('i.product_id, MIN(i.source_name) AS source_name');

        $query = DB::table('products')->joinSub($visible, 'visible', 'visible.product_id', '=', 'products.id')
            ->select('products.id', 'products.code', 'visible.source_name as name');

        if ($search !== '') {
            $query->where(fn ($q) => $q->whereLike('products.code', $search.'%')->orWhereLike('visible.source_name', '%'.$search.'%'));
        }
        $page = $query->orderBy('products.code')->paginate(40)->withQueryString();
        $ids = $page->getCollection()->pluck('id')->all();

        // One batch fetch for all visible rows, not one query per product or warehouse.
        $items = $this->scope->items($context)
            ->leftJoin('product_prices as p', function ($join): void {
                $join->on('i.id', '=', 'p.product_item_id')->where('p.currency', 'IRR')->where('p.type', 'sell_1');
            })
            ->whereIn('i.product_id', $ids)
            ->get(['i.product_id', 'i.warehouse_id', 'i.quantity', 'i.unit_erp_code', 'i.unit_name', 'i.is_active', 'p.amount'])
            ->groupBy('product_id');

        // Database decimal SUM; returned only after per-warehouse and unit checks below.
        $sums = $this->scope->items($context)->whereIn('i.product_id', $ids)->whereIn('i.warehouse_id', $included)
            ->where('i.is_active', true)
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity) AS total')->pluck('total', 'product_id');

        $rows = $page->getCollection()->map(function ($product) use ($items, $sums, $warehouseIds, $included, $referenceId): array {
            $byWarehouse = $items->get($product->id, collect())->groupBy('warehouse_id');
            $stocks = [];
            $units = [];
            $canTotal = $included !== [];
            $referencePrice = null;

            foreach ($warehouseIds as $warehouseId) {
                $matches = $byWarehouse->get($warehouseId, collect());
                $status = 'missing';
                $quantity = null;
                $price = null;
                $unit = null;
                if ($matches->count() > 1) {
                    $status = 'duplicate';
                } elseif ($matches->count() === 1) {
                    $item = $matches->first();
                    $status = !$item->is_active ? 'inactive' : ($item->quantity === null ? 'unknown' : 'known');
                    if ($item->is_active) {
                        $quantity = $item->quantity === null ? null : (string) $item->quantity;
                        $price = $item->amount === null ? null : (string) $item->amount;
                        $unit = $item->unit_name;
                        if ($warehouseId === $referenceId) {
                            $referencePrice = $price;
                        }
                    }
                    if (in_array($warehouseId, $included, true) && $item->unit_erp_code !== null) {
                        $units[] = $item->unit_erp_code;
                    }
                }
                if (in_array($warehouseId, $included, true) && $status !== 'known') {
                    $canTotal = false;
                }
                $stocks[(string) $warehouseId] = ['status' => $status, 'quantity' => $quantity, 'unit' => $unit, 'price' => $price];
            }
            $canTotal = $canTotal && (count($included) === 1 || (count($units) === count($included) && count(array_unique($units)) === 1));
            return [
                'id' => (int) $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'stocks' => (object) $stocks,
                'total' => $canTotal && $sums->get($product->id) !== null ? (string) $sums->get($product->id) : null,
                'reference_price' => $referencePrice,
            ];
        })->all();

        $observed = $context['observed'];

        return [
            'connections' => $connections->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'system' => $row->system])->all(),
            'warehouses' => $warehouses->map(fn ($w) => [
                'id' => (int) $w->id,
                'name' => $w->name,
                'include_in_total' => (bool) $w->include_in_total,
                'is_price_reference' => (bool) $w->is_price_reference,
            ])->all(),
            'filters' => ['connection' => $connectionId, 'warehouse' => $warehouseId, 'q' => $search],
            'snapshot_at' => $observed?->toIso8601String(),
            'stale' => $observed === null || $observed->lessThan(now()->subMinutes((int) config('inventory.stale_after_minutes', 60))),
            'price_reference' => $context['reference_name'],
            'products' => [
                'data' => $rows,
                'total' => $page->total(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'prev_page_url' => $page->previousPageUrl(),
                'next_page_url' => $page->nextPageUrl(),
            ],
        ];
    }
}
