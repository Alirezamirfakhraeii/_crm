<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Persistence\Models;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ImageUploadBatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

final class ImageUploadBatch extends Model
{
    protected $table = 'image_upload_batches';

    protected $fillable = [
        'user_id',
        'status',
        'expires_at',
        'completed_at',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected function casts(): array
    {
        return [
            'status' => ImageUploadBatchStatus::class,
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $batch): void {
            $batch->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(
            ImageUploadItem::class,
            'batch_id'
        );
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->isPast();
    }
}
