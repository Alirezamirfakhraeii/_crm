<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Queries;

use App\Modules\ImageManager\Domain\ValueObjects\ImageCode;
use App\Modules\Inventory\Application\Services\InventoryReadScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Read-only projection of the Inventory and ImageManager tables.
 * No ERP, storage adapter, or remote network calls during a page request.
 */
final class ProductCatalogReader
{
    public function __construct(private readonly InventoryReadScope $scope) {}

    public function listing(?int $connectionId, string $search = '', string $stock = '', string $image = ''): array
    {
        return $this->consistent(function () use ($connectionId, $search, $stock, $image): array {
            $context = $this->context($connectionId);
            $base = $this->products($context);
            $stats = (clone $base)->selectRaw(
                "COUNT(*) AS total, COUNT(CASE WHEN img.status = 'published' AND img.deleted_at IS NULL THEN img.id END) AS with_image"
            )->first();

            $query = $base->select($this->columns());
            if ($search !== '') {
                $query->where(function (Builder $q) use ($search, $context): void {
                    $q->whereLike('products.code', $search.'%')
                        ->orWhereExists($this->scope->items($context, 'search_item')
                            ->selectRaw('1')
                            ->whereColumn('search_item.product_id', 'products.id')
                            ->whereLike('search_item.source_name', '%'.$search.'%'));
                });
            }
            match ($stock) {
                'available' => $query->where('stocks.total', '>', 0),
                'unavailable' => $query->where('stocks.total', '<=', 0),
                'unknown' => $query->whereNull('stocks.total'),
                default => null,
            };
            match ($image) {
                'registered' => $query->where('img.status', 'published')->whereNull('img.deleted_at'),
                'missing' => $query->where(fn ($q) => $q->whereNull('img.id')
                    ->orWhere('img.status', '!=', 'published')->orWhereNotNull('img.deleted_at')),
                default => null,
            };

            $page = $query->orderBy('products.code')->orderBy('products.id')->paginate(24)->withQueryString();

            return [
                ...$this->metadata($context),
                'filters' => ['connection' => $context['connection_id'], 'q' => $search, 'stock' => $stock, 'image' => $image],
                'stats' => ['total' => (int) $stats->total, 'with_image' => (int) $stats->with_image],
                'products' => [
                    'data' => $page->getCollection()->map(fn ($row) => $this->product($row, $context))->all(),
                    'total' => $page->total(),
                    'current_page' => $page->currentPage(),
                    'last_page' => $page->lastPage(),
                    'prev_page_url' => $page->previousPageUrl(),
                    'next_page_url' => $page->nextPageUrl(),
                ],
            ];
        });
    }

    public function detail(?int $connectionId, int $productId): array
    {
        return $this->consistent(function () use ($connectionId, $productId): array {
            $context = $this->context($connectionId);
            $row = $this->products($context, $productId)->select($this->columns())->where('products.id', $productId)->first();
            abort_if($row === null, 404);

            $items = $this->items($context)->where('i.product_id', $productId)
                ->orderBy('i.warehouse_id')->orderBy('i.id')
                ->get([
                    'i.id', 'i.warehouse_id', 'i.external_erp_code', 'i.external_article_id', 'i.source_name',
                    'i.is_active', 'i.quantity', 'i.unit_name', 'i.unit_erp_code', 'i.quantity_cartons',
                    'i.quantity_retail', 'i.count_in_carton', 'i.count_in_package',
                    'i.external_updated_at', 'i.last_synced_at',
                ]);

            // Sale prices only; purchase/cost prices are never returned to the catalog.
            $types = array_map(fn ($number) => 'sell_'.$number, range(1, 10));
            $prices = DB::table('product_prices')->whereIn('product_item_id', $items->pluck('id')->all())
                ->where('currency', 'IRR')->whereIn('type', $types)
                ->get(['product_item_id', 'type', 'amount'])->groupBy('product_item_id');
            $byWarehouse = $items->groupBy('warehouse_id');

            return [
                ...$this->metadata($context),
                'connection_id' => $context['connection_id'],
                'product' => $this->product($row, $context),
                'locations' => $context['warehouses']->map(function ($warehouse) use ($byWarehouse, $prices, $types): array {
                    $matches = $byWarehouse->get($warehouse->id, collect());
                    $first = $matches->first();
                    $status = match (true) {
                        $matches->isEmpty() => 'missing',
                        $matches->count() > 1 => 'duplicate',
                        !$first->is_active => 'inactive',
                        $first->quantity === null => 'unknown',
                        default => 'known',
                    };

                    return [
                        'id' => (int) $warehouse->id,
                        'name' => $warehouse->name,
                        'erp_code' => $warehouse->external_erp_code,
                        'include_in_total' => (bool) $warehouse->include_in_total,
                        'is_price_reference' => (bool) $warehouse->is_price_reference,
                        'status' => $status,
                        'items' => $matches->map(function ($item) use ($prices, $types): array {
                            $amounts = $prices->get($item->id, collect())->keyBy('type');

                            return [
                                'id' => (int) $item->id,
                                'name' => $item->source_name,
                                'erp_code' => $item->external_erp_code,
                                'article_id' => $item->external_article_id,
                                'active' => (bool) $item->is_active,
                                'quantity' => $this->decimal($item->quantity),
                                'unit' => $item->unit_name,
                                'unit_erp_code' => $item->unit_erp_code,
                                'quantity_cartons' => $this->decimal($item->quantity_cartons),
                                'quantity_retail' => $this->decimal($item->quantity_retail),
                                'count_in_carton' => $this->decimal($item->count_in_carton),
                                'count_in_package' => $this->decimal($item->count_in_package),
                                'updated_at' => $this->date($item->external_updated_at),
                                'synced_at' => $this->date($item->last_synced_at),
                                'prices' => collect($types)->mapWithKeys(fn ($type) => [$type => $this->decimal($amounts->get($type)?->amount)])->all(),
                            ];
                        })->values()->all(),
                    ];
                })->values()->all(),
            ];
        });
    }

    private function consistent(callable $callback): array
    {
        return DB::transaction(function () use ($callback): array {
            if (DB::connection()->getDriverName() === 'pgsql' && DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $callback();
        });
    }

    private function context(?int $connectionId): array
    {
        return $this->scope->resolve($connectionId);
    }

    private function metadata(array $context): array
    {
        $observed = $context['observed'];

        return [
            'connections' => $context['connections']->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'system' => $row->system])->all(),
            'snapshot_at' => $observed?->toIso8601String(),
            'stale' => $observed === null || $observed->lessThan(now()->subMinutes((int) config('inventory.stale_after_minutes', 60))),
            'price_reference' => $context['reference_name'],
        ];
    }

    private function items(array $context): Builder
    {
        return $this->scope->items($context);
    }

    private function products(array $context, ?int $productId = null): Builder
    {
        $items = $this->items($context)->when($productId !== null, fn ($q) => $q->where('i.product_id', $productId));
        // A source-specific name prevents another connection overwriting the displayed name.
        $scope = (clone $items)->groupBy('i.product_id')
            ->selectRaw('i.product_id, MIN(i.source_name) AS source_name');
        $reference = (clone $items)->where('i.warehouse_id', $context['reference_id'])
            ->leftJoin('product_prices as price', function ($join): void {
                $join->on('price.product_item_id', '=', 'i.id')->where('price.type', 'sell_1')->where('price.currency', 'IRR');
            })->groupBy('i.product_id')
            ->selectRaw('i.product_id, CASE WHEN COUNT(*) = 1 THEN MAX(i.source_name) END AS source_name,
                CASE WHEN COUNT(*) = 1 AND SUM(CASE WHEN i.is_active THEN 1 ELSE 0 END) = 1 THEN MAX(price.amount) END AS amount');

        // Same conservative rules as the ASA-014 inventory page. A missing, duplicate,
        // inactive, unknown-quantity, or mixed-unit location makes the total unknown.
        // With a single location, no cross-warehouse unit comparison is needed.
        $count = count($context['included_ids']);
        $stocks = (clone $items)->whereIn('i.warehouse_id', $context['included_ids'])
            ->groupBy('i.product_id')
            ->selectRaw('i.product_id, CASE WHEN COUNT(*) = ? AND COUNT(DISTINCT i.warehouse_id) = ?
                AND COUNT(i.quantity) = ? AND (? = 1 OR (COUNT(i.unit_erp_code) = ?
                AND COUNT(DISTINCT i.unit_erp_code) = 1))
                AND SUM(CASE WHEN i.is_active THEN 1 ELSE 0 END) = ?
                THEN SUM(i.quantity) END AS total,
                CASE WHEN COUNT(DISTINCT i.unit_name) = 1 THEN MAX(i.unit_name) END AS unit_name',
                [$count, $count, $count, $count, $count, $count]);

        return DB::table('products')->joinSub($scope, 'scope', 'scope.product_id', '=', 'products.id')
            ->leftJoinSub($reference, 'ref', 'ref.product_id', '=', 'products.id')
            ->leftJoinSub($stocks, 'stocks', 'stocks.product_id', '=', 'products.id')
            // ImageManager normalizes codes to uppercase. Join all statuses so a
            // deleted/unpublished registry record cannot be resurrected by the CDN fallback.
            ->leftJoin('product_images as img', 'img.code', '=', DB::raw('UPPER(products.code)'));
    }

    private function columns(): array
    {
        return [
            'products.id', 'products.code', DB::raw('COALESCE(ref.source_name, scope.source_name) AS name'),
            'ref.amount as reference_price',
            'stocks.total', 'stocks.unit_name', 'img.id as image_id', 'img.disk as image_disk', 'img.storage_path as image_path',
            'img.status as image_status', 'img.deleted_at as image_deleted_at',
        ];
    }

    private function product(object $row, array $context): array
    {
        $registered = $row->image_id !== null && $row->image_status === 'published' && $row->image_deleted_at === null;
        $primary = $registered ? $this->imageUrl($row->image_disk, $row->image_path) : null;
        $isHoloo = $context['connections']->contains(fn ($source) =>
            (int) $source->id === $context['connection_id'] && $source->system === 'holoo'
        );

        // Only generate a candidate URL: no filesystem/HTTP calls or claims of existence.
        // Pending, failed, deleting and deleted records are not bypassed.
        $cdn = $isHoloo && ($row->image_id === null || $registered)
            ? $this->cdnImageUrl($row->code)
            : null;

        return [
            'id' => (int) $row->id,
            'code' => $row->code,
            'name' => $row->name,
            'total' => $this->decimal($row->total),
            'unit' => $row->total === null ? null : $row->unit_name,
            'reference_price' => $this->decimal($row->reference_price),
            'image_registered' => $registered,
            'image_url' => $primary ?? $cdn,
            'image_fallback_url' => $primary !== null && $cdn !== $primary ? $cdn : null,
        ];
    }

    private function cdnImageUrl(string $code): ?string
    {
        $base = config('filesystems.disks.product_ftp.url');
        if (!is_string($base) || strtolower((string) parse_url($base, PHP_URL_SCHEME)) !== 'https') {
            return null;
        }

        try {
            // Match the actual ImageManager naming convention, including case and extension.
            $fileName = (new ImageCode($code))->fileName();
        } catch (InvalidArgumentException) {
            return null;
        }

        return $this->imageUrl('product_ftp', $fileName);
    }

    private function imageUrl(?string $disk, ?string $path): ?string
    {
        if (!in_array($disk, ['image_library', 'product_ftp', 'public'], true) || $path === null) {
            return null;
        }
        $url = config('filesystems.disks.'.$disk.'.url');
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!in_array($parts['scheme'] ?? null, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $segments = explode('/', $path);
        if (str_contains($path, '\\') || array_intersect($segments, ['', '.', '..']) !== []) {
            return null;
        }

        return rtrim($url, '/').'/'.implode('/', array_map('rawurlencode', $segments));
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private function date(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->utc()->toIso8601String();
    }
}
