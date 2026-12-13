<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Resources;

use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ImageUploadBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->items;

        $total = $items->count();

        $counts = $items->countBy(
            fn ($item) => $item->status->value
        );

        $processed = $items->filter(
            fn ($item) => in_array($item->status, [
                ImageUploadItemStatus::Ready,
                ImageUploadItemStatus::Publishing,
                ImageUploadItemStatus::Published,
                ImageUploadItemStatus::Failed,
                ImageUploadItemStatus::Cancelled,
                ImageUploadItemStatus::Expired,
            ], true)
        )->count();

        return [
            'uuid' => $this->uuid,

            'status' => $this->status->value,

            'status_label' => $this->status->label(),

            'total_items' => $total,

            'counts' => [
                'uploaded' => $counts->get('uploaded', 0),
                'processing' => $counts->get('processing', 0),
                'ready' => $counts->get('ready', 0),
                'publishing' => $counts->get('publishing', 0),
                'published' => $counts->get('published', 0),
                'failed' => $counts->get('failed', 0),
                'cancelled' => $counts->get('cancelled', 0),
                'expired' => $counts->get('expired', 0),
            ],

            'progress' => $total > 0
                ? (int) round(($processed / $total) * 100)
                : 0,

            'is_expired' => $this->isExpired(),

            'expires_at' => $this->expires_at?->toIso8601String(),

            'completed_at' => $this->completed_at?->toIso8601String(),

            'created_at' => $this->created_at?->toIso8601String(),

            'items' => ImageUploadItemResource::collection($items),
        ];
    }
}
