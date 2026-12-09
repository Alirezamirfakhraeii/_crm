<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Persistence\Models;

use App\Modules\Customers\Domain\Enums\CustomerAddressType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CustomerAddress extends Model
{
    protected $table = 'customer_addresses';

    protected $fillable = [
        'customer_id',
        'title',
        'type',
        'country_code',
        'province',
        'city',
        'district',
        'address',
        'postal_code',
        'latitude',
        'longitude',
        'is_primary',
    ];

    protected $attributes = [
        'type' => 'other',
        'is_primary' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => CustomerAddressType::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @param Builder<CustomerAddress> $query
     * @return Builder<CustomerAddress>
     */
    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }

    /**
     * @param Builder<CustomerAddress> $query
     * @return Builder<CustomerAddress>
     */
    public function scopeOfType(
        Builder $query,
        CustomerAddressType $type
    ): Builder {
        return $query->where('type', $type->value);
    }

    /**
     * @param Builder<CustomerAddress> $query
     * @return Builder<CustomerAddress>
     */
    public function scopeInCountry(
        Builder $query,
        string $countryCode
    ): Builder {
        return $query->where(
            'country_code',
            strtoupper($countryCode)
        );
    }

    /**
     * @param Builder<CustomerAddress> $query
     * @return Builder<CustomerAddress>
     */
    public function scopeInProvince(
        Builder $query,
        string $province
    ): Builder {
        return $query->where('province', $province);
    }

    /**
     * @param Builder<CustomerAddress> $query
     * @return Builder<CustomerAddress>
     */
    public function scopeInCity(
        Builder $query,
        string $city
    ): Builder {
        return $query->where('city', $city);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null
            && $this->longitude !== null;
    }
}
