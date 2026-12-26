<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Models;

use App\Modules\Integrations\Infrastructure\Persistence\Models\IntegrationConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Warehouse extends Model
{
    protected $table = 'warehouses';

    protected $fillable = [
        'integration_connection_id',
        'external_erp_code',
        'name',
        'is_present',
        'include_in_total',
        'is_price_reference',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_present' => 'boolean',
            'include_in_total' => 'boolean',
            'is_price_reference' => 'boolean',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<IntegrationConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(IntegrationConnection::class, 'integration_connection_id');
    }

    /** @return HasMany<Category, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'warehouse_id');
    }

    /** @return HasMany<ProductItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ProductItem::class, 'warehouse_id');
    }
}
