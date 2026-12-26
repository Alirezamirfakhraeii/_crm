<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Models;

use App\Modules\Integrations\Infrastructure\Persistence\Models\IntegrationSyncRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ProductItem extends Model
{
    protected $table = 'product_items';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'category_id',
        'external_erp_code',
        'external_article_id',
        'source_name',
        'unit_erp_code',
        'unit_name',
        'quantity',
        'quantity_cartons',
        'quantity_retail',
        'quantity_all_invoices',
        'count_in_carton',
        'count_in_package',
        'is_active',
        'is_service',
        'is_present',
        'external_updated_at',
        'last_synced_at',
        'last_seen_sync_run_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'quantity_cartons' => 'decimal:4',
            'quantity_retail' => 'decimal:4',
            'quantity_all_invoices' => 'decimal:4',
            'count_in_carton' => 'decimal:4',
            'count_in_package' => 'decimal:4',
            'is_active' => 'boolean',
            'is_service' => 'boolean',
            'is_present' => 'boolean',
            'external_updated_at' => 'immutable_datetime',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<IntegrationSyncRun, $this> */
    public function lastSeenSyncRun(): BelongsTo
    {
        return $this->belongsTo(IntegrationSyncRun::class, 'last_seen_sync_run_id');
    }

    /** @return HasMany<ProductPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class, 'product_item_id');
    }
}
