<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Persistence\Models;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ProductImageStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

final class ProductImage extends Model
{
    use SoftDeletes;

    protected $table = 'product_images';

    protected $fillable = [
        'code',
        'original_name',
        'file_name',
        'disk',
        'storage_path',
        'mime_type',
        'original_size',
        'optimized_size',
        'width',
        'height',
        'checksum',
        'status',
        'uploaded_by',
        'updated_by',
        'deleted_by',
        'published_at',
    ];

    protected $attributes = [
        'status' => 'pending',
        'mime_type' => 'image/webp',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductImageStatus::class,
            'original_size' => 'integer',
            'optimized_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'published_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $image): void {
            $image->uuid ??= (string) Str::uuid();
        });
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'uploaded_by'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'updated_by'
        );
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'deleted_by'
        );
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ProductImageActivity::class);
    }

    public function uploadItems(): HasMany
    {
        return $this->hasMany(ImageUploadItem::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(
            'status',
            ProductImageStatus::Published->value
        );
    }

    public function isPublished(): bool
    {
        return $this->status === ProductImageStatus::Published
            && ! $this->trashed();
    }

    public function compressionPercentage(): ?float
    {
        if (
            $this->original_size === null
            || $this->original_size <= 0
        ) {
            return null;
        }

        return round(
            (1 - ($this->optimized_size / $this->original_size)) * 100,
            2
        );
    }
}
