<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Infrastructure\Persistence\Models;

use App\Models\User;
use App\Modules\ImageManager\Domain\Enums\ProductImageActivityAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProductImageActivity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'product_image_activities';

    protected $fillable = [
        'product_image_id',
        'user_id',
        'action',
        'old_values',
        'new_values',
        'metadata',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'action' => ProductImageActivityAction::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function productImage(): BelongsTo
    {
        return $this->belongsTo(
            ProductImage::class
        )->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
