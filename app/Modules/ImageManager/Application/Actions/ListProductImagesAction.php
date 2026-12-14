<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Application\Actions;

use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListProductImagesAction
{
    public function execute(array $filters): LengthAwarePaginator
    {
        $query = ProductImage::query()
            ->with([
                'uploader:id,name',
                'updater:id,name',
            ]);

        $status = $filters['status'] ?? 'published';

        if ($status === 'deleted') {
            $query->onlyTrashed();
        } elseif ($status === 'all') {
            $query->withTrashed();
        } else {
            $query->where('status', $status);
        }

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query
                    ->where('code', 'ilike', '%'.$search.'%')
                    ->orWhere('file_name', 'ilike', '%'.$search.'%')
                    ->orWhere('original_name', 'ilike', '%'.$search.'%');
            });
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->orderBy('created_at'),

            'code_asc' => $query->orderBy('code'),

            'code_desc' => $query->orderByDesc('code'),

            'size_asc' => $query->orderBy('optimized_size'),

            'size_desc' => $query->orderByDesc('optimized_size'),

            default => $query->orderByDesc('created_at'),
        };

        return $query
            ->orderByDesc('id')
            ->paginate(
                (int) ($filters['per_page'] ?? 24)
            )
            ->withQueryString();
    }
}
