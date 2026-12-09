<?php

declare(strict_types=1);

namespace App\Modules\Customers\Infrastructure\Persistence\Models;

use App\Models\User;
use App\Modules\Customers\Domain\Enums\CustomerEntityType;
use App\Modules\Customers\Domain\Enums\CustomerLifecycleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

final class Customer extends Model
{
    use SoftDeletes;

    protected $table = 'customers';

    protected $fillable = [
        'customer_code',
        'entity_type',
        'first_name',
        'last_name',
        'company_name',
        'display_name',
        'customer_type_id',
        'acquisition_source_id',
        'lifecycle_status',
        'assigned_user_id',
        'is_active',
    ];

    protected $attributes = [
        'entity_type' => 'unknown',
        'lifecycle_status' => 'unknown',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'entity_type' => CustomerEntityType::class,
            'lifecycle_status' => CustomerLifecycleStatus::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Customer $customer): void {
            if (empty($customer->uuid)) {
                $customer->uuid = (string) Str::uuid();
            }
        });
    }

    // Relationships

    /** @return BelongsTo<CustomerType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(
            CustomerType::class,
            'customer_type_id'
        );
    }

    /** @return BelongsTo<CustomerSource, $this> */
    public function acquisitionSource(): BelongsTo
    {
        return $this->belongsTo(
            CustomerSource::class,
            'acquisition_source_id'
        );
    }

    /** @return BelongsTo<User, $this> */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assigned_user_id'
        );
    }

    /** @return HasMany<CustomerIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(CustomerIdentity::class);
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /** @return HasMany<CustomerNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    /** @return BelongsToMany<CustomerTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(
            CustomerTag::class,
            'customer_tag',
            'customer_id',
            'customer_tag_id'
        )
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    // Query Scopes

    /**
     * @param Builder<Customer> $query
     * @return Builder<Customer>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param Builder<Customer> $query
     * @return Builder<Customer>
     */
    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * @param Builder<Customer> $query
     * @return Builder<Customer>
     */
    public function scopeLifecycle(
        Builder $query,
        CustomerLifecycleStatus $status
    ): Builder {
        return $query->where(
            'lifecycle_status',
            $status->value
        );
    }

    /**
     * @param Builder<Customer> $query
     * @return Builder<Customer>
     */
    public function scopeAssignedTo(
        Builder $query,
        int $userId
    ): Builder {
        return $query->where('assigned_user_id', $userId);
    }

    /**
     * @param Builder<Customer> $query
     * @return Builder<Customer>
     */
    public function scopeSearch(
        Builder $query,
        string $search
    ): Builder {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        $pattern = '%'.$search.'%';

        return $query->where(function (Builder $query) use ($pattern): void {
            $query
                ->where('display_name', 'ilike', $pattern)
                ->orWhere('customer_code', 'ilike', $pattern)
                ->orWhere('company_name', 'ilike', $pattern)
                ->orWhereHas(
                    'contacts',
                    fn (Builder $contacts) => $contacts
                        ->where('value', 'ilike', $pattern)
                        ->orWhere('normalized_value', 'ilike', $pattern)
                );
        });
    }

    // Helpers

    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function isIndividual(): bool
    {
        return $this->entity_type === CustomerEntityType::Individual;
    }

    public function isLegal(): bool
    {
        return $this->entity_type === CustomerEntityType::Legal;
    }
}
