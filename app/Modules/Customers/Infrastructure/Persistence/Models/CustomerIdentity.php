<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Persistence\Models;

use App\Modules\Customers\Domain\Enums\CustomerIdentitySystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CustomerIdentity extends Model
{
    protected $table = 'customer_identities';

    protected $fillable = [
        'customer_id',
        'system',
        'instance_key',
        'external_id',
        'external_code',
        'external_updated_at',
        'last_synced_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'system' => CustomerIdentitySystem::class,
            'external_updated_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @param Builder<CustomerIdentity> $query
     * @return Builder<CustomerIdentity>
     */
    public function scopeForSystem(
        Builder $query,
        CustomerIdentitySystem $system
    ): Builder {
        return $query->where('system', $system->value);
    }

    /**
     * @param Builder<CustomerIdentity> $query
     * @return Builder<CustomerIdentity>
     */
    public function scopeForInstance(
        Builder $query,
        string $instanceKey
    ): Builder {
        return $query->where('instance_key', $instanceKey);
    }

    /**
     * @param Builder<CustomerIdentity> $query
     * @return Builder<CustomerIdentity>
     */
    public function scopeExternal(
        Builder $query,
        CustomerIdentitySystem $system,
        string $instanceKey,
        string $externalId
    ): Builder {
        return $query
            ->where('system', $system->value)
            ->where('instance_key', $instanceKey)
            ->where('external_id', $externalId);
    }

    public function isHoloo(): bool
    {
        return $this->system === CustomerIdentitySystem::Holoo;
    }

    public function isWebsite(): bool
    {
        return $this->system === CustomerIdentitySystem::Website;
    }
}
