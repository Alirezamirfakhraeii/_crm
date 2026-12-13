<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Persistence\Models;

use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

final class ImageUploadItem extends Model
{
    protected $table = 'image_upload_items';

    protected $fillable = [
        'batch_id',
        'product_image_id',
        'code',
        'original_name',
        'original_mime_type',
        'original_path',
        'optimized_path',
        'original_size',
        'optimized_size',
        'width',
        'height',
        'checksum',
        'status',
        'error_message',
        'attempts',
        'processed_at',
        'published_at',
    ];

    protected $attributes = [
        'status' => 'uploaded',
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => ImageUploadItemStatus::class,
            'original_size' => 'integer',
            'optimized_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'attempts' => 'integer',
            'processed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $item): void {
            $item->uuid ??= (string) Str::uuid();
        });
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(
            ImageUploadBatch::class,
            'batch_id'
        );
    }

    public function productImage(): BelongsTo
    {
        return $this->belongsTo(ProductImage::class);
    }

    public function isReady(): bool
    {
        return $this->status === ImageUploadItemStatus::Ready;
    }

    public function isPublished(): bool
    {
        return $this->status === ImageUploadItemStatus::Published;
    }

    public function compressionPercentage(): ?float
    {
        if (
            $this->original_size <= 0
            || $this->optimized_size === null
        ) {
            return null;
        }

        return round(
            (1 - ($this->optimized_size / $this->original_size)) * 100,
            2
        );
    }
}
