<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Product extends Model
{
    protected $table = 'products';

    protected $fillable = [
        'code',
        'name',
    ];

    /** @return HasMany<ProductItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ProductItem::class, 'product_id');
    }
}
