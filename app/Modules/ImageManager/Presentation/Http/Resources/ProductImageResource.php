<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

final class ProductImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,

            'code' => $this->code,

            'file_name' => $this->file_name,

            'original_name' => $this->original_name,

            'mime_type' => $this->mime_type,

            'original_size' => $this->original_size,

            'optimized_size' => $this->optimized_size,

            'width' => $this->width,

            'height' => $this->height,

            'compression_percentage' => $this->compressionPercentage(),

            'status' => $this->status->value,

            'status_label' => $this->status->label(),

            'url' => $this->isPublished()
                ? Storage::disk($this->disk)
                    ->url($this->storage_path)
                : null,

            'can_edit' => $this->disk === config('image-manager.storage.library_disk')
                && ! $this->trashed()
                && $this->status->canEdit(),

            'can_delete' => $this->disk === config('image-manager.storage.library_disk')
                && ! $this->trashed()
                && $this->status->canDelete(),

            'can_restore' => $this->disk === config('image-manager.storage.library_disk')
                && $this->trashed()
                && $this->status->canRestore(),

            'uploaded_by' => $this->whenLoaded(
                'uploader',
                fn () => $this->uploader?->name
            ),

            'updated_by' => $this->whenLoaded(
                'updater',
                fn () => $this->updater?->name
            ),

            'published_at' => $this->published_at?->toIso8601String(),

            'created_at' => $this->created_at?->toIso8601String(),

            'updated_at' => $this->updated_at?->toIso8601String(),

            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
