<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class ProductImageActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $visibleFields = [
            'code',
            'file_name',
            'original_name',
            'original_size',
            'optimized_size',
            'width',
            'height',
            'status',
            'checksum',
        ];

        return [
            'id' => $this->id,

            'action' => $this->action->value,

            'action_label' => $this->action->label(),

            'user' => $this->whenLoaded(
                'user',
                fn () => $this->user?->name
            ),

            'old_values' => Arr::only(
                $this->old_values ?? [],
                $visibleFields,
            ),

            'new_values' => Arr::only(
                $this->new_values ?? [],
                $visibleFields,
            ),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
