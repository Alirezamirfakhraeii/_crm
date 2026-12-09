<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

final class CustomerTag extends Model
{
    protected $table = 'customer_tags';

    protected $fillable = [
        'code',
        'name',
        'color',
        'description',
        'is_active',
    ];

    protected $attributes = [
        'color' => '#64748B',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Customer, $this> */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(
            Customer::class,
            'customer_tag',
            'customer_tag_id',
            'customer_id'
        )
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /**
     * @param Builder<CustomerTag> $query
     * @return Builder<CustomerTag>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
