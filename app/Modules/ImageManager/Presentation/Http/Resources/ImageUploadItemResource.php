<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Resources;

use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ImageUploadItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,

            'code' => $this->code,

            'original_name' => $this->original_name,

            'original_mime_type' => $this->original_mime_type,

            'original_size' => $this->original_size,

            'optimized_size' => $this->optimized_size,

            'width' => $this->width,

            'height' => $this->height,

            'status' => $this->status->value,

            'status_label' => $this->status->label(),

            'compression_percentage' => $this->compressionPercentage(),

            'preview_url' => $this->status === ImageUploadItemStatus::Ready
                && $this->optimized_path !== null
                    ? route('image-manager.items.preview', [
                        'uuid' => $this->uuid,
                    ])
                    : null,

            'can_assign_code' => $this->status->canAssignCode(),

            'can_retry' => $this->status->canRetry(),

            'can_cancel' => $this->status->canCancel(),

            'attempts' => $this->attempts,

            'error_message' => $this->error_message,

            'processed_at' => $this->processed_at?->toIso8601String(),

            'published_at' => $this->published_at?->toIso8601String(),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
