<?php

declare(strict_types=1);

namespace App\Modules\ImageManager\Presentation\Http\Controllers;

use App\Models\User;
use App\Modules\ImageManager\Application\Actions\CreateImageBatchAction;
use App\Modules\ImageManager\Application\Actions\UploadImageAction;
use App\Modules\ImageManager\Application\Services\BatchStatusManager;
use App\Modules\ImageManager\Infrastructure\Persistence\Models\ImageUploadBatch;
use App\Modules\ImageManager\Presentation\Http\Requests\UploadImageRequest;
use App\Modules\ImageManager\Presentation\Http\Resources\ImageUploadBatchResource;
use App\Modules\ImageManager\Presentation\Http\Resources\ImageUploadItemResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class ImageUploadBatchController
{
    public function store(
        Request $request,
        CreateImageBatchAction $action,
    ): JsonResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $batch = $action->execute($user);

        return (new ImageUploadBatchResource(
            $batch->load('items')
        ))
            ->response()
            ->setStatusCode(201);
    }

    public function show(
        Request $request,
        string $uuid,
        BatchStatusManager $statusManager,
    ): ImageUploadBatchResource {
        $batch = ImageUploadBatch::query()
            ->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $statusManager->refresh($batch->id);

        return new ImageUploadBatchResource(
            $batch->refresh()->load('items')
        );
    }

    public function upload(
        UploadImageRequest $request,
        string $uuid,
        UploadImageAction $action,
    ): JsonResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $file = $request->file('image');

        abort_unless($file instanceof UploadedFile, 422);

        $item = $action->execute(
            $user,
            $uuid,
            $file,
        );

        return (new ImageUploadItemResource($item))
            ->response()
            ->setStatusCode(201);
    }
}
