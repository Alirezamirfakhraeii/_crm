<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Modules\ImageManager\Domain\Enums\ImageUploadItemStatus;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadItem;
use App\Modules\ImageManager\Infrastructure\Storage\ImageStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ImagePreviewController
{
    public function __invoke(
        Request $request,
        string $uuid,
        ImageStorage $storage,
    ): BinaryFileResponse {
        $item = ImageUploadItem::query()
            ->where('uuid', $uuid)
            ->whereHas('batch', function ($query) use ($request) {
                $query->where(
                    'user_id',
                    $request->user()->id
                );
            })
            ->with('batch')
            ->firstOrFail();

        abort_if($item->batch->isExpired(), 410);

        abort_unless(
            $item->status === ImageUploadItemStatus::Ready,
            404
        );

        abort_if($item->optimized_path === null, 404);

        $path = $storage->stagingPath(
            $item->optimized_path
        );

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
