<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Persistence\Models;

use App\Modules\Customers\Domain\Enums\CustomerContactType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CustomerContact extends Model
{
    protected $table = 'customer_contacts';

    protected $fillable = [
        'customer_id',
        'type',
        'label',
        'value',
        'normalized_value',
        'is_primary',
        'verified_at',
    ];

    protected $attributes = [
        'is_primary' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => CustomerContactType::class,
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @param Builder<CustomerContact> $query
     * @return Builder<CustomerContact>
     */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }

    /**
     * @param Builder<CustomerContact> $query
     * @return Builder<CustomerContact>
     */
    public function scopeVerified(Builder $query): Builder
    {
        return $query->whereNotNull('verified_at');
    }

    /**
     * @param Builder<CustomerContact> $query
     * @return Builder<CustomerContact>
     */
    public function scopeOfType(
        Builder $query,
        CustomerContactType $type
    ): Builder {
        return $query->where('type', $type->value);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }
}
