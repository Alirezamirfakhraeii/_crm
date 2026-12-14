<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Models\User;
use App\Modules\ImageManager\Application\Actions\DeleteImageAction;
use App\Modules\ImageManager\Application\Actions\ListProductImagesAction;
use App\Modules\ImageManager\Application\Actions\RenameImageAction;
use App\Modules\ImageManager\Application\Actions\ReplaceImageAction;
use App\Modules\ImageManager\Application\Actions\RestoreImageAction;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ProductImage;
use App\Modules\ImageManager\Presentation\Http\Requests\ListProductImagesRequest;
use App\Modules\ImageManager\Presentation\Http\Requests\RenameImageRequest;
use App\Modules\ImageManager\Presentation\Http\Requests\ReplaceImageRequest;
use App\Modules\ImageManager\Presentation\Http\Resources\ProductImageActivityResource;
use App\Modules\ImageManager\Presentation\Http\Resources\ProductImageResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;

final class ProductImageController
{
    public function index(
        ListProductImagesRequest $request,
        ListProductImagesAction $action,
    ): AnonymousResourceCollection {
        return ProductImageResource::collection(
            $action->execute($request->validated())
        );
    }

    public function show(string $uuid): ProductImageResource
    {
        $image = ProductImage::withTrashed()
            ->with([
                'uploader:id,name',
                'updater:id,name',
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();

        return new ProductImageResource($image);
    }

    public function rename(
        RenameImageRequest $request,
        string $uuid,
        RenameImageAction $action,
    ): ProductImageResource {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $image = $action->execute(
            $user,
            $uuid,
            $request->validated('code'),
            $request->ip(),
        );

        return $this->resource($image);
    }

    public function replace(
        ReplaceImageRequest $request,
        string $uuid,
        ReplaceImageAction $action,
    ): ProductImageResource {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $file = $request->file('image');

        abort_unless($file instanceof UploadedFile, 422);

        $image = $action->execute(
            $user,
            $uuid,
            $file,
            $request->ip(),
        );

        return $this->resource($image);
    }

    public function destroy(
        Request $request,
        string $uuid,
        DeleteImageAction $action,
    ): ProductImageResource {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $image = $action->execute(
            $user,
            $uuid,
            $request->ip(),
        );

        return $this->resource($image);
    }

    public function restore(
        Request $request,
        string $uuid,
        RestoreImageAction $action,
    ): ProductImageResource {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $image = $action->execute(
            $user,
            $uuid,
            $request->ip(),
        );

        return $this->resource($image);
    }

    public function activities(
        Request $request,
        string $uuid,
    ): AnonymousResourceCollection {
        $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $image = ProductImage::withTrashed()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $activities = $image->activities()
            ->with('user:id,name')
            ->latest('id')
            ->paginate(30);

        return ProductImageActivityResource::collection(
            $activities
        );
    }

    private function resource(
        ProductImage $image,
    ): ProductImageResource {
        return new ProductImageResource(
            $image->load([
                'uploader:id,name',
                'updater:id,name',
            ])
        );
    }
}
